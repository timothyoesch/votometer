<?php

namespace App\Documents;

use App\Enums\DocumentKind;
use App\Models\Affair;
use App\Models\AffairDocument;
use App\Models\AffairDocumentVersion;
use App\Models\User;
use App\Support\Audit;
use App\Support\RichText\InvalidRichTextException;
use App\Support\RichText\TiptapRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Text documents of an affair (D-098): every save is a version, a save
 * based on an older version is refused (no live co-editing), old versions
 * can be restored, and one text per affair can be the Briefing.
 */
class TextDocuments
{
    /** @var array<string, mixed> */
    public const EMPTY = ['type' => 'doc', 'content' => [['type' => 'paragraph']]];

    /**
     * @param  array<string, mixed>|null  $body
     */
    public function create(Affair $affair, string $title, ?array $body, User $author): AffairDocument
    {
        $body ??= self::EMPTY;
        $rendered = $this->render($body);

        return DB::transaction(function () use ($affair, $title, $body, $rendered, $author) {
            $document = new AffairDocument(['kind' => DocumentKind::Text, 'title' => $title]);
            $document->forceFill([
                'workspace_id' => $affair->workspace_id,
                'affair_id' => $affair->id,
                'body_json' => $body,
                'body_html' => $rendered['html'],
                'body_text' => $rendered['text'],
                'version' => 1,
                'created_by' => $author->id,
                'updated_by' => $author->id,
            ])->save();

            $this->recordVersion($document, $author);

            return $document;
        });
    }

    /**
     * Saves a new version. $basedOn is the version the author started from:
     * if someone else saved in between, nothing is overwritten.
     *
     * @param  array<string, mixed>  $body
     * @return bool false: nothing changed, no new version
     */
    public function save(AffairDocument $document, string $title, array $body, int $basedOn, User $author): bool
    {
        $rendered = $this->render($body);

        return DB::transaction(function () use ($document, $title, $body, $basedOn, $rendered, $author) {
            /** @var AffairDocument $current */
            $current = AffairDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($current->version !== $basedOn) {
                throw ValidationException::withMessages(['version' => __('affairs.documents.text.conflict', [
                    'name' => $current->updater->name ?? __('affairs.documents.text.someone'),
                    'time' => $current->updated_at?->timezone('Europe/Zurich')->format('H:i'),
                ])]);
            }

            if ($current->title === $title && $current->body_json == $body) {
                return false;
            }

            $current->forceFill([
                'title' => $title,
                'body_json' => $body,
                'body_html' => $rendered['html'],
                'body_text' => $rendered['text'],
                'version' => $current->version + 1,
                'updated_by' => $author->id,
            ])->save();
            $this->recordVersion($current, $author);
            $document->setRawAttributes($current->getAttributes(), true);

            return true;
        });
    }

    /**
     * Restoring is a new save with the old title and text.
     */
    public function restore(AffairDocument $document, AffairDocumentVersion $version, User $author): void
    {
        $rendered = $this->render($version->body_json);

        DB::transaction(function () use ($document, $version, $rendered, $author) {
            /** @var AffairDocument $current */
            $current = AffairDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $current->forceFill([
                'title' => $version->title,
                'body_json' => $version->body_json,
                'body_html' => $rendered['html'],
                'body_text' => $rendered['text'],
                'version' => $current->version + 1,
                'updated_by' => $author->id,
            ])->save();
            $this->recordVersion($current, $author, $version->version);
        });

        Audit::log('document.restored', $document, ['affair_id' => $document->affair_id, 'version' => $version->version], $author);
    }

    /**
     * Makes the text the Briefing of its affair, replacing any other.
     */
    public function pin(AffairDocument $document, User $by): void
    {
        DB::transaction(function () use ($document) {
            AffairDocument::query()->where('affair_id', $document->affair_id)->where('is_briefing', true)
                ->whereKeyNot($document->id)->update(['is_briefing' => false]);
            $document->forceFill(['is_briefing' => true])->save();
        });

        Audit::log('document.pinned', $document, ['affair_id' => $document->affair_id], $by);
    }

    public function unpin(AffairDocument $document, User $by): void
    {
        $document->forceFill(['is_briefing' => false])->save();

        Audit::log('document.unpinned', $document, ['affair_id' => $document->affair_id], $by);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{html: string, text: string, mentions: list<int>}
     */
    public function render(array $body): array
    {
        try {
            return TiptapRenderer::forDocuments()->render($body);
        } catch (InvalidRichTextException) {
            throw ValidationException::withMessages(['body' => __('affairs.documents.text.invalid')]);
        }
    }

    private function recordVersion(AffairDocument $document, User $author, ?int $restoredFrom = null): void
    {
        $version = new AffairDocumentVersion([
            'affair_document_id' => $document->id,
            'version' => $document->version,
            'title' => $document->title,
            'body_json' => $document->body_json,
            'author_id' => $author->id,
            'restored_from' => $restoredFrom,
        ]);
        $version->workspace_id = $document->workspace_id;
        $version->save();
    }
}
