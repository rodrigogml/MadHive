<?php

declare(strict_types=1);

use App\Conversation\Service\ConversationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

check(config('database.default') === 'mysql' && config('madhive.transport') === 'simulated',
    'O teste exige o MySQL local e transporte simulado.');
check(str_starts_with(DB::selectOne('SELECT VERSION() AS version')->version, '9.'), 'Esperado MySQL 9.');

// Os dois processos chegam juntos à transação. Nenhum usa a fila normal da aplicação.
if (($argv[1] ?? '') === 'submit') {
    [, , $id, $key, $reply, $start] = $argv;
    config(['queue.connections.database.queue' => 'test-'.$id]);
    $data = [
        'clientMessageId' => $key,
        'revision' => hash_file('sha256', config('madhive.briefing')),
        'text' => $reply === '-' ? 'Entrevista de teste' : 'Resposta '.$key,
        'replyTo' => $reply === '-' ? null : $reply,
    ];
    while (microtime(true) < (float) $start) {
        usleep(1000);
    }
    try {
        echo app(ConversationService::class)->submit($id, $data);
    } catch (HttpException $e) {
        echo $e->getStatusCode();
    }
    exit;
}

function race(string $id, string $reply = '-'): array
{
    $key = (string) Str::uuid();
    $start = (string) (microtime(true) + 1);
    $children = [];
    foreach ([$key, $reply === '-' ? $key : (string) Str::uuid()] as $request) {
        $process = new Process([PHP_BINARY, __FILE__, 'submit', $id, $request, $reply, $start]);
        $process->start();
        $children[] = $process;
    }
    $answers = [];
    foreach ($children as $child) {
        check($child->wait() === 0, 'Falha em um processo de teste.');
        $answers[] = trim($child->getOutput());
    }

    return $answers;
}

$id = (string) Str::uuid();
$queue = 'test-'.$id;
$jobs = DB::table('jobs')->where('queue', $queue);
$turns = DB::table('turns')->where('conversation_id', $id);
try {
    [$one, $two] = race($id);
    check(Str::isUuid($one) && $one === $two && $jobs->count() === 1 && $turns->count() === 1, 'Reenvio duplicado.');
    echo "Um recibo e um job para dois envios idênticos.\n";

    $worker = new Process([PHP_BINARY, base_path('artisan'), 'queue:work', 'database', '--queue='.$queue, '--once', '--sleep=0']);
    $worker->mustRun();
    $turn = $turns->first();
    check($turn->state === 'needs_creator' && $jobs->count() === 0, 'O Discovery não publicou a pergunta.');
    $answers = race($id, $turn->response_id);
    check(count(array_filter($answers, Str::isUuid(...))) === 1 && in_array('409', $answers, true)
        && $jobs->count() === 1 && $turns->count() === 2, 'As respostas à mesma pergunta não foram serializadas.');
    echo "Uma resposta aceita e um conflito para a mesma pausa.\n";

    $worker->mustRun();
    check($turns->latest('id')->value('state') === 'continue' && $jobs->count() === 0, 'A retomada falhou.');
    echo "Retomada em outro processo PHP concluída.\n";
} finally {
    $jobs->delete();
    DB::table('conversations')->where('id', $id)->where('title', 'Entrevista de teste')->delete();
}
