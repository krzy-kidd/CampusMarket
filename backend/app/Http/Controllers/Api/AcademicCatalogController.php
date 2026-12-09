<?php

namespace App\Http\Controllers\Api;

use App\Support\WmsuAcademicCatalog;
use Illuminate\Http\JsonResponse;

class AcademicCatalogController
{
    public function __invoke(): JsonResponse
    {
        return response()
            ->json(WmsuAcademicCatalog::all())
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
