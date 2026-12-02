<?php

namespace App\Console\Commands;

use App\Services\StaticReaderExporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reader:export-static
    {--path= : Output directory (defaults to static-reader/public/data)}')]
#[Description('Export published scripture, word studies, and the concordance as static JSON for the GitHub Pages reader')]
class ExportStaticReader extends Command
{
    public function handle(StaticReaderExporter $exporter): int
    {
        ini_set('memory_limit', '2G');
        $path = (string) ($this->option('path') ?: base_path('static-reader/public/data'));

        $result = $exporter->export($path);

        $this->info("Static reader data exported to {$path}");
        $this->table(['Version', 'Books', 'Chapters', 'Words', 'Lemmas', 'Files', 'Size'], [[
            $result['version'], $result['books'], $result['chapters'], $result['words'],
            $result['lemmas'], $result['files'], number_format((int) $result['bytes'] / 1048576, 1).' MB',
        ]]);
        $this->line('Commit static-reader/public/data and push to main to redeploy GitHub Pages.');

        return self::SUCCESS;
    }
}
