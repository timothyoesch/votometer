<?php

namespace App\Notifications\Support;

use App\Committees\CommitteeVisibility;
use App\Enums\CommentKind;
use App\Models\Comment;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * What a notification may say about a comment (D-107): its text and where
 * it was written, except for contact logs and Kommission content, which get
 * a link only (D-090 rule 2).
 */
final class CommentText
{
    public static function mayQuote(Comment $comment): bool
    {
        return $comment->kind !== CommentKind::ContactLog && ! CommitteeVisibility::isCommitteeContent($comment);
    }

    /**
     * «25.059 Pelzimport», or the person for a general note; null when only
     * a link may be sent.
     */
    public static function where(Comment $comment): ?string
    {
        if (! self::mayQuote($comment)) {
            return null;
        }

        $affair = $comment->affair;
        if ($affair !== null) {
            return trim(($affair->short_number ?? '').' '.$affair->title);
        }

        return null;
    }

    public static function excerpt(Comment $comment, int $limit = 140): ?string
    {
        return self::mayQuote($comment) && ! $comment->trashed() ? Str::limit(trim($comment->body_text), $limit) : null;
    }

    /**
     * Plain text for a Markdown mail line: Markdown syntax in the comment
     * stays literal, HTML is escaped by the mail template.
     */
    public static function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $text);
    }

    /**
     * The comment's paragraphs as quoted lines.
     */
    public static function quote(MailMessage $mail, Comment $comment): MailMessage
    {
        foreach (preg_split('/\R+/', trim($comment->body_text)) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $mail->line('> '.self::plain(trim($paragraph)));
            }
        }

        return $mail;
    }

    /**
     * Every e-mail links to the preferences, signed, so no login is needed.
     */
    public static function footer(MailMessage $mail, object $notifiable): MailMessage
    {
        if ($notifiable instanceof User) {
            $mail->line(__('notifications.mail.preferences', ['url' => URL::signedRoute('notifications.manage', ['user' => $notifiable->id])]));
        }

        return $mail;
    }

    /**
     * Where a comment is shown: the Entscheid page for a comment in its
     * context (Kommission comments show only there), else the Geschäft,
     * else the person page.
     */
    public static function url(Comment $comment): string
    {
        $slug = Workspace::query()->whereKey($comment->workspace_id)->value('slug');
        $anchor = '#comment-'.$comment->id;

        if ($comment->context_vote_id !== null && CommitteeVisibility::isCommitteeContent($comment)) {
            return route('workspaces.affairs.votes.show', [$slug, $comment->affair_id, $comment->context_vote_id]).$anchor;
        }

        return ($comment->affair_id === null
            ? route('workspaces.people.show', [$slug, (int) $comment->commentable_id])
            : route('workspaces.affairs.show', [$slug, $comment->affair_id])).$anchor;
    }
}
