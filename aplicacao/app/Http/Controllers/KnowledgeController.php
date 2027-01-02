<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class KnowledgeController
{
    public function navigation(Request $request, NavigationCatalog $navigation): JsonResponse
    {
        $input = $request->validate(['stage' => ['sometimes', 'required', 'string', Rule::enum(NavigationStage::class)]]);
        $stage = isset($input['stage']) ? NavigationStage::from($input['stage']) : null;

        return response()->json($navigation->read($stage));
    }
}
