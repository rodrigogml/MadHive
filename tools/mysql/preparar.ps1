# Executar no terminal local do usuário que rodará a aplicação.
[CmdletBinding()]
param([switch]$Criar)

$ErrorActionPreference = 'Stop'
$php = (Get-Command php.exe -CommandType Application | Select-Object -First 1).Source
$script = Join-Path $PSScriptRoot 'preparar.php'

& $php $script --verificar
if ($LASTEXITCODE -ne 0) { throw 'Verifique o ambiente antes de continuar.' }
if (-not $Criar) { return }
if (Test-Path -LiteralPath (Join-Path $env:LOCALAPPDATA 'MadHive\mysql\madhive_app.json')) { return }

$usuario = Read-Host 'Conta administrativa do MySQL 9 local para criar o banco madhive'
if ([string]::IsNullOrWhiteSpace($usuario)) { throw 'Informe o usuario administrativo.' }
$senha = Read-Host 'Senha administrativa (somente para esta execucao)' -AsSecureString
try {
    $credencial = [System.Net.NetworkCredential]::new($usuario, $senha)
    $OutputEncoding = [System.Text.UTF8Encoding]::new($false)
    @{user = $usuario; password = $credencial.Password} |
        ConvertTo-Json -Compress |
        & $php $script --criar
    if ($LASTEXITCODE -ne 0) { throw 'A configuracao do banco nao foi concluida.' }
} finally {
    $credencial = $null
    $senha.Dispose()
}
