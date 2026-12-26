param([ValidateSet('iniciar', 'status', 'parar')][string]$Acao = 'iniciar')

$ErrorActionPreference = 'Stop'
$php = (Get-Command php.exe -CommandType Application | Select-Object -First 1).Source
$public = Join-Path $PSScriptRoot 'public'
$porta = 8787
$endereco = "0.0.0.0:$porta"
$url = "http://127.0.0.1:$porta"
$router = Join-Path $PSScriptRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$artisan = Join-Path $PSScriptRoot 'artisan'
$services = @(
    @{ Name = 'Web'; Path = $public; Arguments = "-d display_errors=0 -S $endereco `"$router`"" },
    @{ Name = 'Discovery'; Path = $PSScriptRoot; Arguments = "`"$artisan`" queue:work database --sleep=1 --tries=1 --timeout=150" },
    @{ Name = 'CodexAuth'; Path = $PSScriptRoot; Arguments = "`"$artisan`" queue:work codex-auth --queue=codex-auth --sleep=1 --tries=1 --timeout=960" }
)
$processes = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'"
foreach ($service in $services) {
    $running = @($processes | Where-Object { $_.CommandLine -and $_.CommandLine.EndsWith($service.Arguments) })
    if ($Acao -eq 'parar') {
        foreach ($process in $running) {
            if ($service.Name -ne 'Web') {
                & $php $artisan queue:restart
                if ($LASTEXITCODE -ne 0) { throw 'Falha ao solicitar encerramento do worker.' }
                $timeout = if ($service.Name -eq 'CodexAuth') { 975 } else { 165 }
                Wait-Process -Id $process.ProcessId -Timeout $timeout -ErrorAction SilentlyContinue
                if (Get-Process -Id $process.ProcessId -ErrorAction SilentlyContinue) {
                    throw 'Aguarde o fim do turno antes de reiniciar.'
                }
            } else {
                Stop-Process -Id $process.ProcessId
            }
        }
        continue
    }
    if (!$running.Count) {
        if ($Acao -eq 'status') { Write-Output "$($service.Name) inativo"; continue }
        if (!(Test-Path -LiteralPath $router) -or !(Test-Path -LiteralPath (Join-Path $public 'build\manifest.json'))) {
            throw 'Instale as dependencias e execute npm run build antes de iniciar.'
        }
        if ($service.Name -eq 'Web' -and (Get-NetTCPConnection -LocalPort $porta -State Listen -ErrorAction SilentlyContinue)) {
            throw "A porta $porta ja esta em uso."
        }
        $started = Start-Process -FilePath $php -ArgumentList $service.Arguments -WorkingDirectory $service.Path -WindowStyle Hidden -PassThru
        Start-Sleep -Milliseconds 600
        if ($started.HasExited) { throw "Falha ao iniciar $($service.Name)." }
    }
    if ($service.Name -eq 'Web') {
        $null = Invoke-WebRequest -Uri "$url/up" -TimeoutSec 8 -UseBasicParsing
        Write-Output "$url/login | MadHive"
        Get-NetIPAddress -AddressFamily IPv4 -AddressState Preferred |
            Where-Object { $_.IPAddress -notmatch '^(127\.|169\.254\.)' } |
            ForEach-Object { Write-Output "$($_.InterfaceAlias) | http://$($_.IPAddress):$porta/login" }
    } else { Write-Output "Worker $($service.Name) ativo." }
}
