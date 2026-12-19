<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Integrations\Registry\NodeCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** List the built-in nodes, outside any workspace. */
final class NodeCatalogController extends Controller
{
    /** List them, optionally of one category or matching a search. */
    public function index(Request $request, NodeCatalog $catalog): JsonResponse
    {
        return ApiResponse::success(['nodes' => $catalog->entries($request->string('category')->toString(), $request->string('search')->toString())]);
    }
}
