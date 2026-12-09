<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadBuilderPdfRequest;
use App\Models\Page;
use App\Services\BlockMediaService;
use Illuminate\Http\JsonResponse;

class PageBuilderPdfController extends Controller
{
    /**
     * Crée un document PDF et renvoie l'option à ajouter au champ « Document PDF » du bloc.
     * Aucun bloc n'est créé : le builder lie le document au bloc à l'enregistrement.
     */
    public function store(UploadBuilderPdfRequest $request, Page $page, BlockMediaService $media): JsonResponse
    {
        $document = $media->createPdfDocument($request);

        return response()->json([
            'document' => ['value' => $document->id, 'label' => $document->title],
        ], 201);
    }
}
