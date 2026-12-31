<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A busca usa TRANSLATE e REGEXP_REPLACE, do PostgreSQL. O SQLite, que só roda os testes, não tem essas funções.
        if (DB::getDriverName() === 'sqlite') {
            DB::getPdo()->sqliteCreateFunction('TRANSLATE', fn (?string $texto, string $de, string $para) => $texto === null
                ? null
                : strtr($texto, array_combine(mb_str_split($de), mb_str_split($para))), 3);
            DB::getPdo()->sqliteCreateFunction('REGEXP_REPLACE', fn (?string $texto, string $expressao, string $troca) => $texto === null
                ? null
                : preg_replace("/{$expressao}/u", $troca, $texto), 4);
        }
    }
}
