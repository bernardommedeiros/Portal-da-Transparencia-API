<?php

namespace App\Http\Controllers;

use App\Models\Despesa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComprovanteController extends Controller
{
    public function show(Despesa $despesa): StreamedResponse
    {
        abort_unless($despesa->comprovante_path && Storage::exists($despesa->comprovante_path), 404);

        return Storage::response($despesa->comprovante_path, headers: [
            'Content-Type' => $despesa->comprovante_mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, Despesa $despesa): JsonResponse
    {
        $request->validate(['file' => ['bail', 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);

        $arquivo = $request->file('file');
        $anterior = $despesa->comprovante_path;
        $caminho = $arquivo->store('comprovantes');

        abort_if($caminho === false, 500, 'Não foi possível salvar o arquivo.');

        $despesa->forceFill([
            'comprovante_path' => $caminho,
            'comprovante_mime' => $arquivo->getMimeType(),
        ])->save();

        if ($anterior) {
            Storage::delete($anterior);
        }

        return response()->json($despesa->load(['orgao', 'fornecedor']), 201);
    }

    public function destroy(Despesa $despesa): Response
    {
        abort_unless($despesa->comprovante_path, 404);

        $caminho = $despesa->comprovante_path;
        $despesa->forceFill(['comprovante_path' => null, 'comprovante_mime' => null])->save();
        Storage::delete($caminho);

        return response()->noContent();
    }
}
