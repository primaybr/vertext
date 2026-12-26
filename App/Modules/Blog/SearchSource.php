<?php

declare(strict_types=1);

namespace App\Modules\Blog;

use App\CMS\I18n;
use Core\Database\Connection;
use Core\Model;

/** What the Search module can find of the blog. */
final class SearchSource
{
    /**
     * @param  list<string> $ids Empty for all
     * @return list<array{id: string, title: string, body: string, url: string}>
     */
    public static function items(Connection $db, array $ids): array
    {
        $posts = Model::on($db, 'posts')->select('id, title, body, excerpt, slug, lang')
            ->whereIn(['status' => ['published', 'scheduled']] + ($ids === [] ? [] : ['id' => $ids]))->whereNull('deleted_at');
        $base  = ltrim(Module::basePath() . '/', '/');
        $roots = [];

        return array_map(static function (array $post) use ($base, &$roots): array {
            $roots[$post['lang']] ??= I18n::pathIn($post['lang'], '', $base);

            return ['id' => $post['id'], 'title' => $post['title'], 'body' => $post['body'] . ' ' . $post['excerpt'], 'url' => $roots[$post['lang']] . $post['slug']];
        }, $posts->get() ?: []);
    }
}
