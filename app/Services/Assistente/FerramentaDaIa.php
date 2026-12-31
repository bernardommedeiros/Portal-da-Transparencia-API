<?php

namespace App\Services\Assistente;

use App\Services\Assistente\Ferramentas\Ferramenta;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

/** Liga uma ferramenta do portal ao pacote de IA. Nenhum erro sai daqui: o pacote gravaria a consulta no log. */
class FerramentaDaIa implements Tool
{
    public function __construct(private readonly Ferramenta $ferramenta, private readonly Conversa $conversa) {}

    public function name(): string
    {
        return $this->ferramenta->nome();
    }

    public function description(): string
    {
        return $this->ferramenta->descricao();
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->ferramenta->parametros($schema);
    }

    public function handle(Request $request): string
    {
        if (! $this->conversa->podeConsultar($this->ferramenta->nome())) {
            return self::json(['erro' => 'O limite de consultas desta pergunta acabou. Responda com o que já tem.']);
        }

        try {
            $resultado = $this->ferramenta->executar($request->all());
        } catch (ConsultaRecusada $e) {
            array_push($this->conversa->opcoes, ...$e->opcoes);

            return self::json(['erro' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('assistente: a consulta falhou', ['ferramenta' => $this->ferramenta->nome(), 'erro' => $e::class]);
            $this->conversa->consultaFalhou = true;

            return self::json(['erro' => 'A consulta falhou. Diga que não foi possível consultar agora.']);
        }

        $this->conversa->resultados[] = $resultado;

        return self::json($resultado->dados);
    }

    /** @param array<string, mixed> $dados */
    private static function json(array $dados): string
    {
        return (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
