<?php

namespace App\Integrations\Tv;

/** Confere se uma fonte ao vivo está mesmo transmitindo. */
interface StreamProbe
{
    /** @return 'ok'|'none'|'ended'|'unchecked' ended = a fonte avisou que acabou; unchecked = não dá para conferir (sem chave do YouTube) */
    public function check(string $provider, string $ref): string;

    /** Consegue conferir este tipo de fonte com o que está configurado? */
    public function supports(string $provider): bool;
}
