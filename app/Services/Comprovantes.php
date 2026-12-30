<?php

namespace App\Services;

use App\Models\Despesa;
use App\Support\MetadadosDeImagem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Mantém o arquivo e a despesa em acordo. O arquivo antigo só é apagado depois que o banco confirma a mudança:
 * se algo falhar no meio, pode sobrar um arquivo sem uso, mas nunca uma despesa apontando para um que não existe.
 */
class Comprovantes
{
    private const PASTA = 'comprovantes';

    public function anexar(Despesa $despesa, UploadedFile $arquivo): Despesa
    {
        try {
            $conteudo = MetadadosDeImagem::remover($arquivo->getContent());
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['file' => 'A imagem está corrompida. Envie outro arquivo.']);
        }

        $caminho = self::PASTA.'/'.$arquivo->hashName();
        abort_unless(Storage::put($caminho, $conteudo), 500, 'Não foi possível salvar o arquivo. Tente novamente em instantes.');

        try {
            [$despesa, $anterior] = $this->trocar($despesa, $caminho, $arquivo->getMimeType());
        } catch (Throwable $e) {
            Storage::delete($caminho);

            throw $e;
        }

        $this->apagar($anterior);

        return $despesa;
    }

    public function remover(Despesa $despesa): void
    {
        [, $anterior] = $this->trocar($despesa, null, null);

        abort_if($anterior === null, 404);
        $this->apagar($anterior);
    }

    public function excluirDespesa(Despesa $despesa): void
    {
        $caminho = DB::transaction(function () use ($despesa) {
            $atual = $this->travar($despesa);
            $atual->delete();

            return $atual->comprovante_path;
        });

        $this->apagar($caminho);
    }

    /** @return array{Despesa, string|null} a despesa atualizada e o caminho do arquivo anterior */
    private function trocar(Despesa $despesa, ?string $caminho, ?string $mime): array
    {
        return DB::transaction(function () use ($despesa, $caminho, $mime) {
            $atual = $this->travar($despesa);
            $anterior = $atual->comprovante_path;
            $atual->forceFill(['comprovante_path' => $caminho, 'comprovante_mime' => $mime])->save();

            return [$atual, $anterior];
        });
    }

    /** Dois envios ao mesmo tempo entram em fila, e cada um enxerga o arquivo que o outro deixou. */
    private function travar(Despesa $despesa): Despesa
    {
        return Despesa::query()->lockForUpdate()->findOrFail($despesa->id);
    }

    private function apagar(?string $caminho): void
    {
        if ($caminho && ! Storage::delete($caminho)) {
            report("Comprovante sem uso não foi apagado do armazenamento: {$caminho}");
        }
    }
}
