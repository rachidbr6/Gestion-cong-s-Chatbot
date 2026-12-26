<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Assistant\Assistant;
use Conges\Http\Context;
use Conges\Http\Response;

final class AssistantController
{
    /** @param array<string, string> $params */
    public function ask(Context $c, array $params): Response
    {
        $user = $c->user();
        $question = $c->request->input('question');
        if (mb_strlen($question) > Assistant::MAX_LENGTH) {
            return Response::json(['error' => sprintf('Posez une question plus courte (%d caractères au plus).', Assistant::MAX_LENGTH)], 422);
        }
        $intent = $c->request->input('intent');
        $reply = $c->app->assistant()->answer($user, $question, $intent === '' ? null : $intent);

        return Response::json($reply->toArray());
    }
}
