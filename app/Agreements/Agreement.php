<?php

namespace App\Agreements;

/**
 * Versioned texts that users accept (D-102). The text and its version live in
 * `resources/agreements/{value}.md`; raising the version asks everyone again.
 */
enum Agreement: string
{
    /** Every user, at first sign-in and after each new version. */
    case Terms = 'nutzungsbedingungen';

    /** Kreis members, before they see Kommission content. */
    case Committee = 'kommissions-vereinbarung';

    public function document(): AgreementDocument
    {
        return AgreementDocument::load($this);
    }

    public function version(): int
    {
        return $this->document()->version;
    }
}
