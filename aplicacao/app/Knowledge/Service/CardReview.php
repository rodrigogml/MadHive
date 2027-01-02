<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use App\Knowledge\Exception\CardReviewChanged;
use UnexpectedValueException;

/** Confere a revisão do cartão e de todos os seus caminhos antes de encaminhá-lo à Hexa. */
final readonly class CardReview
{
    public function __construct(private NavigationCatalog $catalog) {}

    /**
     * O cliente identifica a seleção. Todo o conteúdo é resolvido no servidor no momento do envio.
     *
     * @return array{focus:string, revision:string, resources:list<array{id:string,kind:string,content:string}>}
     *
     * @throws CardReviewChanged Se a definição ou uma de suas dependências mudou desde a consulta.
     */
    public function resolve(string $id, string $revision): array
    {
        try {
            $current = $this->catalog->review($id);
        } catch (UnexpectedValueException) {
            abort(422, 'Não foi possível consultar o cartão. Confira as definições antes de reenviar.');
        }

        abort_if($current === null, 422, 'O cartão selecionado não está disponível no catálogo corporativo.');
        if (! hash_equals($current['revision'], $revision)) {
            throw new CardReviewChanged;
        }

        return $current;
    }
}
