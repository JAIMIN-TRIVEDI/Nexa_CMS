# Create the local pair only on a new checkout. Never replace a fixture.
$ErrorActionPreference = 'Stop'
$compose = Join-Path $PSScriptRoot 'compose.yaml'
$sql = Join-Path $PSScriptRoot 'accounts.sql'
if ((Test-Path $compose) -and (Test-Path $sql)) { return }
if ((Test-Path $compose) -or (Test-Path $sql)) { throw 'Incomplete fixture pair. Preserve and check the local files.' }

$app = [guid]::NewGuid().ToString('N')
$migrator = [guid]::NewGuid().ToString('N')
foreach ($name in 'accounts.sql','compose.yaml') {
    $template = Join-Path $PSScriptRoot ($name.Replace('.', '.template.'))
    $content = [IO.File]::ReadAllText($template).Replace('__APP__',$app).Replace('__MIGRATOR__',$migrator)
    $stream = [IO.File]::Open((Join-Path $PSScriptRoot $name), [IO.FileMode]::CreateNew)
    try {
        $bytes = [Text.Encoding]::UTF8.GetBytes($content)
        $stream.Write($bytes, 0, $bytes.Length)
    } finally { $stream.Dispose() }
}
