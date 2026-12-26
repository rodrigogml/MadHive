<?php

declare(strict_types=1);

namespace App\Codex\Installer;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/** Isola o npm das configurações pessoais e só executa o Codex após conferir o editor no Windows. */
class WindowsCodexPackage
{
    // Valida a unidade antes de consultar o arquivo. Recusa pontos de junção
    // e links em todo o caminho, inclusive em pastas que redirecionam à rede.
    private const string LOCAL_FILE = <<<'POWERSHELL'
        $ErrorActionPreference = 'Stop'
        $binary = $env:MADHIVE_CODEX_BINARY
        $path = [IO.Path]::GetPathRoot($binary)
        if ([IO.DriveInfo]::new($path).DriveType -notin 'Fixed', 'Removable') { exit 1 }
        foreach ($part in $binary.Substring($path.Length).Split('\')) {
            $path = [IO.Path]::Combine($path, $part)
            if ([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) { exit 1 }
        }
        if (-not [IO.File]::Exists($binary)) { exit 1 }
        POWERSHELL;

    private const string SIGNATURE = <<<'POWERSHELL'
        $ErrorActionPreference = 'Stop'
        Import-Module (Join-Path $PSHOME 'Modules/Microsoft.PowerShell.Security/Microsoft.PowerShell.Security.psd1')
        $signature = Get-AuthenticodeSignature -LiteralPath $env:MADHIVE_CODEX_BINARY
        if ($signature.Status -eq 'Valid' -and $signature.SignerCertificate.GetNameInfo(
            [System.Security.Cryptography.X509Certificates.X509NameType]::SimpleName, $false
        ) -eq 'OpenAI OpCo, LLC') { exit 0 }
        exit 1
        POWERSHELL;

    /**
     * @param  list<string>  $arguments  Operação e opções definidas pelo instalador.
     *
     * @throws RuntimeException Se o Node.js, o npm ou o registro oficial estiverem indisponíveis.
     */
    public function npm(array $arguments, string $work): string
    {
        $node = (new ExecutableFinder)->find('node.exe');
        if ($node === null || strcasecmp(basename($node), 'node.exe') !== 0
            || ! preg_match('~\A[A-Za-z]:[\\\\/]~', $node)
            || ! is_file($npm = dirname($node).'/node_modules/npm/bin/npm-cli.js')) {
            throw new RuntimeException('Instale o Node.js com npm para usar o instalador do Codex CLI.');
        }

        return $this->run([
            $node, $npm, ...$arguments, '--registry=https://registry.npmjs.org/', '--@openai:registry=https://registry.npmjs.org/',
            '--prefix='.$work, '--cache='.$work.'/cache', '--userconfig='.$work.'/user.npmrc',
            '--globalconfig='.$work.'/global.npmrc', '--ignore-scripts', '--no-global',
            '--no-audit', '--no-fund', '--no-update-notifier', '--fetch-retries=1',
        ], $work, $arguments[0] === 'view' ? 20 : 180, 'Não foi possível obter o Codex CLI no registro oficial do npm.');
    }

    /**
     * @throws RuntimeException Se a assinatura Authenticode ou a versão do executável não puderem ser confirmadas.
     */
    public function verify(string $binary, string $version, string $work): void
    {
        $this->verifySignature($binary, $work);

        $error = 'O executável não confirmou a versão solicitada do Codex CLI.';
        $output = $this->run([$binary, '--version'], $work, 10, $error, ['CODEX_HOME' => $work, 'CODEX_SQLITE_HOME' => $work]);
        if (trim($output) !== 'codex-cli '.$version) {
            throw new RuntimeException($error);
        }
    }

    /**
     * Sem pasta de instalação, exige um arquivo local e usa o diretório do
     * próprio PowerShell. O caminho é passado como dado, sem executar o arquivo.
     *
     * @throws RuntimeException Se o Windows não confirmar a assinatura da OpenAI.
     */
    public function verifySignature(string $binary, ?string $work = null): void
    {
        $powershell = (getenv('SystemRoot', true) ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe';
        $script = ($work === null ? self::LOCAL_FILE."\n" : '').self::SIGNATURE;
        $this->run(
            [$powershell, '-NoProfile', '-NonInteractive', '-Command', $script],
            $work ?? dirname($powershell), 20, 'O Windows não confirmou a assinatura da OpenAI no Codex CLI.',
            ['MADHIVE_CODEX_BINARY' => $binary],
        );
    }

    /** Limita o ambiente herdado e mantém comandos, caminhos e saídas de erro fora das mensagens públicas. */
    private function run(array $command, string $work, int $timeout, string $error, array $environment = []): string
    {
        // O servidor PHP e o CLI expõem listas diferentes em $_SERVER no Windows.
        // Reponha o ambiente mínimo do sistema antes de iniciar Node e PowerShell.
        $allowed = [
            'SYSTEMROOT', 'WINDIR', 'COMSPEC', 'PATH', 'PATHEXT', 'TEMP', 'TMP',
            'USERPROFILE', 'LOCALAPPDATA', 'APPDATA', 'PROGRAMFILES', 'PROGRAMDATA',
            'PROCESSOR_ARCHITECTURE', 'PROCESSOR_ARCHITEW6432',
        ];
        foreach (array_keys(getenv() + $_ENV) as $key) {
            if (! in_array(strtoupper((string) $key), $allowed, true)) {
                $environment[$key] ??= false;
            }
        }
        foreach ($allowed as $name) {
            $environment[$name] = getenv($name, true);
        }

        try {
            $process = new Process($command, $work, $environment, timeout: $timeout);
            if ($process->run() === 0) {
                return $process->getOutput();
            }
        } catch (Throwable) {
            throw new RuntimeException($error);
        }

        throw new RuntimeException($error);
    }
}
