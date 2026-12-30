<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComprovanteRequest;
use App\Http\Resources\DespesaResource;
use App\Models\Despesa;
use App\Services\Comprovantes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComprovanteController extends Controller
{
    public function __construct(private readonly Comprovantes $comprovantes) {}

    public function show(Despesa $despesa): StreamedResponse
    {
        abort_unless($despesa->comprovante_path && Storage::exists($despesa->comprovante_path), 404);

        return Storage::response($despesa->comprovante_path, headers: ['Content-Type' => $despesa->comprovante_mime]);
    }

    public function store(ComprovanteRequest $request, Despesa $despesa): JsonResponse
    {
        return DespesaResource::make($this->comprovantes->anexar($despesa, $request->file('file')))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Despesa $despesa): Response
    {
        $this->comprovantes->remover($despesa);

        return response()->noContent();
    }
}
