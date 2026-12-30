<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

final class KnowledgeController
{
    public function navigation(Request $request, NavigationCatalog $navigation): JsonResponse
    {
        $input = $request->validate(['stage' => ['sometimes', 'required', 'string', Rule::enum(NavigationStage::class)]]);
        $stage = isset($input['stage']) ? NavigationStage::from($input['stage']) : null;

        return response()->json($navigation->read($stage));
    }

    public function __invoke(CardReview $review): JsonResponse
    {
        try {
            return response()->json($review->catalog());
        } catch (UnexpectedValueException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
