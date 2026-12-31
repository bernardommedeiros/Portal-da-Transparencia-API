<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComprovanteRequest;
use App\Http\Resources\DespesaResource;
use App\Models\Despesa;
use App\Services\Comprovantes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class ComprovanteController extends Controller
{
    public function __construct(private readonly Comprovantes $comprovantes) {}

    public function show(Request $request, Despesa $despesa): BaseResponse
    {
        abort_unless($despesa->comprovante_path !== null && $despesa->comprovante_path !== '', 404);
        abort_unless(Storage::exists($despesa->comprovante_path), 404);

        $etag = '"'.md5($despesa->comprovante_path).'"';
        $ifNoneMatch = array_map(
            fn (string $tag) => str_starts_with($tag, 'W/') ? substr($tag, 2) : $tag,
            $request->getETags(),
        );
        if (in_array('*', $ifNoneMatch, true) || in_array($etag, $ifNoneMatch, true)) {
            return response()->noContent(304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, no-cache',
            ]);
        }

        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'private, no-cache',
        ];
        if ($despesa->comprovante_mime !== null) {
            $headers['Content-Type'] = $despesa->comprovante_mime;
        }

        return Storage::response($despesa->comprovante_path, headers: $headers);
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
