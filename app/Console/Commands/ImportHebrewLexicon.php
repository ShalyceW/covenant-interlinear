<?php

namespace App\Console\Commands;

use App\Services\StepBibleLexiconImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lexicon:import-tbesh
    {file : Path to the published TBESH (Hebrew) or TBESG (Greek) tab-separated file}
    {--only=* : Import only these Strong\'s numbers, such as G3137}
    {--repair-name-senses : Switch entries still showing a person or place sense to the word\'s ordinary sense}')]
#[Description('Import the STEPBible TBESH Hebrew or TBESG Greek lexicon without overwriting curated lemma fields')]
class ImportHebrewLexicon extends Command
{
    public function handle(StepBibleLexiconImporter $importer): int
    {
        // Blank values (--only=) are ignored rather than matched.
        $only = array_values(array_filter((array) $this->option('only'), fn (?string $strongs): bool => filled($strongs)));
        $result = $importer->import((string) $this->argument('file'), $only === [] ? null : $only, (bool) $this->option('repair-name-senses'));
        $this->info('STEPBible lexicon import complete.');
        $this->table(['Extended entries', 'Created', 'Updated', 'Preserved'], [[
            $result['read'], $result['created'], $result['updated'], $result['preserved'],
        ]]);

        return self::SUCCESS;
    }
}
