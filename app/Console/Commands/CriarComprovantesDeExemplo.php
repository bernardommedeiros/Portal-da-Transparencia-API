<?php

namespace App\Console\Commands;

use App\Services\ComprovantesDeExemplo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:comprovantes')]
#[Description('Anexa recibos fictícios às despesas de demonstração que ainda não têm comprovante')]
class CriarComprovantesDeExemplo extends Command
{
    public function handle(ComprovantesDeExemplo $exemplos): int
    {
        $this->info("Comprovantes de exemplo criados: {$exemplos->criar()}.");

        return self::SUCCESS;
    }
}
