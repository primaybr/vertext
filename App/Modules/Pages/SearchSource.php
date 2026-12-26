<?php

declare(strict_types=1);

namespace App\Modules\Pages;

use App\CMS\I18n;
use Core\Database\Connection;
use Core\Model;

/** What the Search module can find of the pages. */
final class SearchSource
{
    /**
     * @param  list<string> $ids Empty for all
     * @return list<array{id: string, title: string, body: string, url: string}>
     */
    public static function items(Connection $db, array $ids): array
    {
        $pages = Model::on($db, 'pages')->select('id, title, content, slug, lang')
            ->whereIn(['status' => ['published', 'scheduled']] + ($ids === [] ? [] : ['id' => $ids]))->whereNull('deleted_at');
        $roots = [];

        return array_map(static function (array $page) use (&$roots): array {
            $roots[$page['lang']] ??= I18n::pathIn($page['lang'], '', '');

            return ['id' => $page['id'], 'title' => $page['title'], 'body' => (string) $page['content'], 'url' => $roots[$page['lang']] . ltrim($page['slug'], '/')];
        }, $pages->get() ?: []);
    }
}
