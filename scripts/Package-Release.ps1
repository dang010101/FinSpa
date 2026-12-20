param([string]$OutputDirectory=(Join-Path $PSScriptRoot '..\storage\releases'))
$ErrorActionPreference='Stop'
$project=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$out=[IO.Path]::GetFullPath($OutputDirectory)
$storage=[IO.Path]::GetFullPath((Join-Path $project 'storage'))
if(-not $out.StartsWith($storage+[IO.Path]::DirectorySeparatorChar,[StringComparison]::OrdinalIgnoreCase)){throw 'Release output must stay inside target storage'}
New-Item -ItemType Directory -Path $out -Force | Out-Null
$zip=Join-Path $out ('FinSpa-PHPThuan-'+(Get-Date -Format yyyyMMdd-HHmmss)+'.zip')
Add-Type -AssemblyName System.IO.Compression
$stream=[IO.File]::Open($zip,[IO.FileMode]::CreateNew)
$archive=[IO.Compression.ZipArchive]::new($stream,[IO.Compression.ZipArchiveMode]::Create)
$count=0
try{
    # Chỉ đóng gói file nguồn/tài sản; không duyệt runtime lớn/secret để rồi loại sau.
    $roots=@('app','views','config','database','bin','tests','resources','public','docs','licenses','scripts')
    foreach($root in $roots){
        Get-ChildItem -LiteralPath (Join-Path $project $root) -File -Recurse | ForEach-Object {
            $relative=$_.FullName.Substring($project.Length+1).Replace('\','/')
            if($relative -eq 'config/local.php' -or $relative.StartsWith('public/storage/catalog/') -or $relative -eq 'scripts/setup-isolated-db.php'){return}
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive,$_.FullName,$relative,[IO.Compression.CompressionLevel]::Optimal) | Out-Null
            $count++
        }
    }
    foreach($file in @('bootstrap.php','README.md','AGENTS.md','CHUYEN_DOI_PHP_THUAN.md','THIRD_PARTY_NOTICES.md','.gitignore','package.json','package-lock.json','vite.config.js','storage/.gitkeep')){
        $path=Join-Path $project $file
        if(Test-Path -LiteralPath $path){[IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive,$path,$file,[IO.Compression.CompressionLevel]::Optimal)|Out-Null;$count++}
    }
}finally{$archive.Dispose();$stream.Dispose()}
$checksum=(Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash
Set-Content -LiteralPath ($zip+'.sha256') -Value ($checksum+'  '+[IO.Path]::GetFileName($zip)) -Encoding ascii
Write-Output "Packaged $count files: $zip"
