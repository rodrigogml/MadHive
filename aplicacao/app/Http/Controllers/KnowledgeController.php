<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\NavigationCatalog;
use Illuminate\Http\JsonResponse;
use UnexpectedValueException;

final class KnowledgeController
{
    public function navigation(NavigationCatalog $navigation): JsonResponse
    {
        return response()->json($navigation->read());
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
