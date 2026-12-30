<?php

use App\Knowledge\Service\NavigationCatalog;
use Illuminate\Support\Facades\Artisan;

Artisan::command('knowledge:validate {--json : Emite o relatório em JSON}', function (NavigationCatalog $catalog): int {
    $report = $catalog->validate();
    if ($this->option('json')) {
        $this->line(json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    } else {
        $this->line(sprintf('%d dimensões · %d cartões · %d ocorrências', $report['dimensions'], $report['cards'], count($report['issues'])));
        foreach ($report['issues'] as $issue) {
            $this->line("[{$issue['severity']}] {$issue['message']}");
        }
        $this->line($report['valid'] ? 'Navegação válida.' : 'Navegação inválida.');
    }

    return $report['valid'] ? 0 : 1;
})->purpose('Valida os cartões da navegação, suas enumerações e dependências.');
