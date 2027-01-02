<?php

namespace App\Services\XBookmarks;

use Carbon\Carbon;

/**
 * Arma el mensaje de Slack de un guardado: autor, texto completo, enlace, fecha, imágenes y post citado.
 * El texto es dato de un tercero: se escapa (&, <, >) para que no dispare menciones ni enlaces de Slack.
 */
class BookmarkFormatter
{
    private const CHUNK = 2900;          // límite de Slack por sección: 3000 (se corta ya escapado)
    private const MAX_TEXT = 20000;
    private const MAX_IMAGES = 4;

    /** @param array{data:array,includes:array} $page contexto de la página (usuarios, medios, posts citados) */
    public function format(array $tweet, array $includes): array
    {
        $users  = collect($includes['users'] ?? [])->keyBy('id');
        $media  = collect($includes['media'] ?? [])->keyBy('media_key');
        $quotes = collect($includes['tweets'] ?? [])->keyBy('id');

        $author = $users->get($tweet['author_id'] ?? '');
        $handle = $author['username'] ?? null;
        $name   = $author['name'] ?? ($handle ?? 'Autor desconocido');
        $url    = $this->url($handle, $tweet['id']);
        $date   = $this->date($tweet['created_at'] ?? null);

        $blocks = [[
            'type' => 'section',
            'text' => ['type' => 'mrkdwn', 'text' => '*' . $this->escape($name) . '*' . ($handle ? ' (@' . $this->escape($handle) . ')' : '') . ($date ? " · {$date}" : '')],
        ]];

        foreach ($this->chunks($this->fullText($tweet)) as $chunk) {
            $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $chunk]];
        }

        $quoted = collect($tweet['referenced_tweets'] ?? [])->firstWhere('type', 'quoted');
        if ($quoted && ($q = $quotes->get($quoted['id']))) {
            $qAuthor = $users->get($q['author_id'] ?? '');
            $qHandle = $qAuthor['username'] ?? null;
            $head    = 'Cita a *' . $this->escape($qAuthor['name'] ?? ($qHandle ?? 'otro autor')) . '*' . ($qHandle ? ' (@' . $this->escape($qHandle) . ')' : '');
            $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $head . ":\n" . $this->quote($this->fullText($q)) . "\n<" . $this->url($qHandle, $q['id']) . '|Ver post citado>']];
        } elseif ($quoted) {
            $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '_Cita a otro post que X no devolvió (borrado o protegido)._']];
        }

        $images = 0;
        foreach ($tweet['attachments']['media_keys'] ?? [] as $key) {
            $m = $media->get($key);
            $src = $m ? (($m['type'] ?? '') === 'photo' ? ($m['url'] ?? null) : ($m['preview_image_url'] ?? null)) : null;
            if ($src && $images < self::MAX_IMAGES) {
                $alt = ($m['type'] ?? '') === 'photo' ? ($m['alt_text'] ?? 'Imagen del post') : 'Vista previa de ' . ($m['type'] ?? 'video') . ' (ver en X)';
                $blocks[] = ['type' => 'image', 'image_url' => $src, 'alt_text' => mb_substr($alt, 0, 1900)];
                $images++;
            }
        }

        $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => "<{$url}|Ver en X>"]]];

        return [
            'text'   => 'Guardado de X: ' . ($handle ? '@' . $handle : $name) . ' ' . $url,
            'blocks' => $blocks,
        ];
    }

    /** Texto completo: note_tweet si existe (posts largos) y enlaces t.co reemplazados por el destino real. */
    public function fullText(array $tweet): string
    {
        $note = $tweet['note_tweet'] ?? null;
        $text = (string) ($note['text'] ?? $tweet['text'] ?? '');
        $urls = $note['entities']['urls'] ?? $tweet['entities']['urls'] ?? [];

        foreach ($urls as $u) {
            if (!empty($u['url']) && !empty($u['expanded_url'])) {
                // Los adjuntos (fotos, post citado) ya se muestran aparte: su t.co final sobra.
                $text = str_replace($u['url'], str_contains($u['expanded_url'], '/photo/') || str_contains($u['expanded_url'], '/video/') ? '' : $u['expanded_url'], $text);
            }
        }

        return html_entity_decode(trim($text), ENT_QUOTES);
    }

    private function chunks(string $text): array
    {
        $text = mb_substr($text, 0, self::MAX_TEXT);
        if ($text === '') {
            return ['_(sin texto)_'];
        }
        return mb_str_split($this->escape($text), self::CHUNK);
    }

    private function quote(string $text): string
    {
        $text = mb_substr($text, 0, 2000) . (mb_strlen($text) > 2000 ? '…' : '');
        return '> ' . str_replace("\n", "\n> ", $this->escape($text));
    }

    private function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    private function url(?string $handle, string $id): string
    {
        return 'https://x.com/' . ($handle ?: 'i') . '/status/' . $id;
    }

    private function date(?string $iso): ?string
    {
        return $iso ? Carbon::parse($iso)->setTimezone('America/Argentina/Buenos_Aires')->format('d/m/Y H:i') . ' (ART)' : null;
    }
}
