<?php

declare(strict_types=1);

namespace App\Knowledge\Exception;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class CardReviewChanged extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('O cartão ou seus vínculos mudaram. Reabra Cartões de definição e selecione Revisar novamente.');
    }
}
