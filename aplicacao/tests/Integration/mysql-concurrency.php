<?php

declare(strict_types=1);

use App\Access\Entity\User;
use App\Conversation\Service\ChatService;
use App\Knowledge\Service\HexaService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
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

check(config('database.default') === 'mysql', 'O teste exige MySQL.');
check(str_starts_with(DB::selectOne('SELECT VERSION() AS version')->version, '9.'), 'Esperado MySQL 9.');

// O worker de teste consome apenas a fila exclusiva do ensaio e nunca invoca o CLI.
if (($argv[1] ?? '') === 'work') {
    check(Str::isUuid($argv[2] ?? ''), 'Fila de teste inválida.');
    $app->instance(HexaService::class, new class extends HexaService
    {
        public function __construct() {}

        public function turn(
            string $text, array $preferences, ?string $continuation = null, array $history = [], ?array $review = null, array $attachments = [],
        ): array {
            if ($continuation === null) {
                return ['status' => 'needs_creator', 'text' => 'Qual é o objetivo?', 'continuation' => 'pausa-teste'];
            }
            check($continuation === 'pausa-teste', 'Pausa incorreta.');

            return ['status' => 'completed', 'text' => 'Consulta concluída.'];
        }
    });
    exit(Artisan::call('queue:work', [
        'connection' => 'database', '--queue' => 'test-'.$argv[2], '--once' => true, '--sleep' => 0,
    ]));
}

// Os dois processos chegam juntos à transação.
if (($argv[1] ?? '') === 'submit') {
    [, , $id, $key, $reply, $start, $owner] = $argv;
    check(Str::isUuid($id) && Str::isUuid($key), 'Identificador de teste inválido.');
    config(['queue.connections.database.queue' => 'test-'.$id]);
    $text = $reply === '-' ? 'Consulta de teste' : 'Resposta '.$key;
    while (microtime(true) < (float) $start) {
        usleep(1000);
    }
    try {
        echo app(ChatService::class)->submit((int) $owner, $id, $key, $text, $reply === '-' ? null : $reply);
    } catch (HttpException $e) {
        echo $e->getStatusCode();
    }
    exit;
}

function race(int $owner, string $id, string $reply = '-'): array
{
    $key = (string) Str::uuid();
    $start = (string) (microtime(true) + 1);
    $children = [];
    foreach ([$key, $reply === '-' ? $key : (string) Str::uuid()] as $request) {
        $process = new Process([PHP_BINARY, __FILE__, 'submit', $id, $request, $reply, $start, (string) $owner]);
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
$owner = User::create(['name' => 'Teste de concorrência', 'email' => $id.'@example.invalid', 'password' => Str::random(64)]);
try {
    [$one, $two] = race($owner->id, $id);
    check(Str::isUuid($one) && $one === $two && $jobs->count() === 1 && $turns->count() === 1, 'Reenvio duplicado.');
    echo "Um recibo e um job para dois envios idênticos.\n";

    $worker = new Process([PHP_BINARY, __FILE__, 'work', $id]);
    $worker->mustRun();
    $turn = $turns->first();
    check($turn->state === 'needs_creator' && $jobs->count() === 0, 'A Hexa não publicou a pergunta.');
    $answers = race($owner->id, $id, $turn->response_id);
    check(count(array_filter($answers, Str::isUuid(...))) === 1 && in_array('409', $answers, true)
        && $jobs->count() === 1 && $turns->count() === 2, 'As respostas à mesma pergunta não foram serializadas.');
    echo "Uma resposta aceita e um conflito para a mesma pausa.\n";

    $worker->mustRun();
    check($turns->latest('id')->value('state') === 'completed' && $jobs->count() === 0, 'A retomada falhou.');
    echo "Retomada em outro processo PHP concluída.\n";
} finally {
    $jobs->delete();
    DB::table('conversations')->where('id', $id)->where('user_id', $owner->id)->delete();
    $owner->delete();
}
