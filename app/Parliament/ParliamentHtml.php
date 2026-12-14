<?php

namespace App\Parliament;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The parliament API returns HTML (submitted text, reasons, Federal Council
 * answers). It is external input: everything is reduced to a small allowlist
 * before it is stored and rendered (D-061).
 */
final class ParliamentHtml
{
    /**
     * Fields of a Business record that hold text, keyed by our column.
     */
    public const array FIELDS = [
        'submitted_text' => 'SubmittedText',
        'reason_text' => 'ReasonText',
        'federal_council_response_text' => 'FederalCouncilResponseText',
        'federal_council_proposal_text' => 'FederalCouncilProposalText',
        'initial_situation' => 'InitialSituation',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(mixed $html): ?string
    {
        if (! is_string($html) || trim($html) === '') {
            return null;
        }

        $clean = self::sanitizer()->sanitize($html);

        // Drop paragraphs that only hold whitespace or &nbsp; (frequent in the API's HTML).
        $clean = (string) preg_replace('#<(p|h[2-4])>(\s|&nbsp;|&\#160;|\x{00A0}|<br\s*/?>)*</\1>#u', '', $clean);
        $clean = trim($clean);

        $visible = trim(html_entity_decode(strip_tags($clean)), " \t\n\r\0\x0B\u{00A0}");

        return $visible === '' ? null : $clean;
    }

    /**
     * The text columns for an OfficialAffair from a raw Business record.
     *
     * @param  array<string, mixed>  $business
     * @return array<string, string|null>
     */
    public static function texts(array $business): array
    {
        $texts = [];

        foreach (self::FIELDS as $column => $field) {
            $texts[$column] = self::clean($business[$field] ?? null);
        }

        return $texts;
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig)
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks(false)
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->forceAttribute('a', 'target', '_blank')
                ->withMaxInputLength(200_000);

            foreach (['p', 'br', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'h4', 'blockquote'] as $element) {
                $config = $config->allowElement($element);
            }

            $config = $config->allowElement('a', ['href']);

            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }
}
