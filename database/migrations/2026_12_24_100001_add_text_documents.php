<?php

use App\Support\RichText\TiptapRenderer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Text documents with versions, and the Briefing (D-098). Every non-empty
 * `affairs.summary` becomes a pinned text document «Briefing»; the column
 * stays until Phase 15.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affair_documents', function (Blueprint $table) {
            $table->jsonb('body_json')->nullable()->after('url');
            $table->longText('body_html')->nullable()->after('body_json');
            $table->longText('body_text')->nullable()->after('body_html');
            // Counts the saves; a save based on an older one is refused.
            $table->unsignedInteger('version')->default(0)->after('body_text');
            $table->boolean('is_briefing')->default(false)->after('version');
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        // One Briefing per affair.
        DB::statement('create unique index affair_documents_briefing_unique on affair_documents (affair_id) where is_briefing');

        Schema::create('affair_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affair_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->jsonb('body_json');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // Restored from this version.
            $table->unsignedInteger('restored_from')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['affair_document_id', 'version']);
        });

        $now = now();
        $affairs = DB::table('affairs')->whereNotNull('summary')->whereRaw("trim(summary) <> ''")->get(['id', 'workspace_id', 'summary']);

        foreach ($affairs as $affair) {
            $body = self::fromPlainText((string) $affair->summary);
            $rendered = TiptapRenderer::forDocuments()->render($body);
            $id = (string) Str::uuid7();

            DB::table('affair_documents')->insert([
                'id' => $id,
                'workspace_id' => $affair->workspace_id,
                'affair_id' => $affair->id,
                'kind' => 'text',
                'title' => 'Briefing',
                'body_json' => json_encode($body, JSON_THROW_ON_ERROR),
                'body_html' => $rendered['html'],
                'body_text' => $rendered['text'],
                'version' => 1,
                'is_briefing' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('affair_document_versions')->insert([
                'workspace_id' => $affair->workspace_id,
                'affair_document_id' => $id,
                'version' => 1,
                'title' => 'Briefing',
                'body_json' => json_encode($body, JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('affair_document_versions');
        DB::table('affair_documents')->where('kind', 'text')->delete();
        DB::statement('drop index if exists affair_documents_briefing_unique');

        Schema::table('affair_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['body_json', 'body_html', 'body_text', 'version', 'is_briefing']);
        });
    }

    /**
     * Blank lines separate paragraphs, single line breaks stay.
     *
     * @return array<string, mixed>
     */
    public static function fromPlainText(string $text): array
    {
        $paragraphs = preg_split('/\R\s*\R/u', trim(str_replace("\r\n", "\n", $text))) ?: [];

        return ['type' => 'doc', 'content' => array_map(function (string $paragraph) {
            $content = [];
            foreach (preg_split('/\R/u', trim($paragraph)) ?: [] as $i => $line) {
                if ($i > 0) {
                    $content[] = ['type' => 'hardBreak'];
                }
                if ($line !== '') {
                    $content[] = ['type' => 'text', 'text' => $line];
                }
            }

            return ['type' => 'paragraph', 'content' => $content];
        }, $paragraphs)];
    }
};
