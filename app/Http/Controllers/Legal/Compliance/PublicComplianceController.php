<?php

namespace App\Http\Controllers\Legal\Compliance;

use App\Http\Controllers\Controller;
use App\Support\Compliance\ArticleMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PublicComplianceController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'no-cache',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' https: http:; frame-src https://docs.google.com https://drive.google.com https://www.youtube-nocookie.com https://player.vimeo.com; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
    ];

    public function index(Request $request)
    {
        $catalog = $this->catalog();
        $page = $request->query('page', 'home');
        if (!in_array($page, ['home', 'knowledge', 'article', 'rules', 'curriculum', 'search'], true)) {
            $page = 'home';
        }

        $categories = collect($catalog['categories'])->sortBy('sort_order')->keyBy('id');
        $views = DB::table('compliance_public_article_views')->pluck('views', 'source_article_id');
        $articles = collect($catalog['articles'])->map(function ($article) use ($categories, $views) {
            $category = $categories[$article['category_id']];
            $article['views'] = (int) $article['views'] + (int) ($views[$article['id']] ?? 0);

            return $article + [
                'cat_name' => $category['name'],
                'cat_icon' => $category['icon'],
                'cat_color' => $category['color'],
                'cat_slug' => $category['slug'],
            ];
        })->keyBy('id');
        $article = $page === 'article' && is_scalar($request->query('id')) ? $articles->get((string) $request->query('id')) : null;
        if ($page === 'article' && $article === null) {
            $page = 'home';
        }
        if ($article && $request->isMethod('GET')) {
            $table = DB::table('compliance_public_article_views');
            $table->insertOrIgnore(['source_article_id' => $article['id'], 'views' => 0]);
            $table->where('source_article_id', $article['id'])->increment('views');
        }

        $rules = collect($catalog['rules'])->sortBy('sort_order')->map(function ($rule) use ($categories) {
            return $rule + ['cat_name' => $categories[$rule['category_id'] ?? '']['name'] ?? null];
        });
        $highlights = collect($catalog['compliance'])->sortBy('sort_order');
        $sessions = collect($catalog['sessions'])->sortBy([['session_date', 'desc'], ['start_time', 'desc']]);
        $catSlug = $request->query('cat');
        $activeCategory = is_string($catSlug) ? $categories->firstWhere('slug', $catSlug) : null;
        $articlesByCategory = $articles->groupBy('category_id');
        $input = $request->query('q', '');
        $search = $page === 'search' && is_string($input) ? mb_substr(trim($input), 0, 160) : '';

        return response()->view('legal.compliance.public.portal', [
            'page' => $page,
            'portalUrl' => route('compliance.public.index', [], false),
            'categories' => $categories,
            'article' => $article,
            'active_cat' => $activeCategory,
            'stats' => [
                'articles' => $articles->count(), 'rules' => $rules->count(), 'sessions' => $sessions->count(),
                'completed' => $sessions->where('status', 'completed')->count(),
            ],
            'compliance_items' => $highlights,
            'featured_articles' => $articles->where('is_featured', true)->sortByDesc('updated_at')->take(6),
            'upcoming' => $sessions->where('status', 'upcoming')->sortBy([['session_date', 'asc'], ['start_time', 'asc']])->take(3)->all(),
            'articlesByCategory' => $articlesByCategory,
            'articles' => $articles->when($activeCategory, fn ($rows) => $rows->where('category_id', $activeCategory['id']))
                ->sortBy([['is_featured', 'desc'], ['updated_at', 'desc']])->all(),
            'related' => $article ? $articlesByCategory[$article['category_id']]->where('id', '!=', $article['id'])->take(4)->all() : [],
            'dos' => $rules->where('type', 'do'),
            'donts' => $rules->where('type', 'dont'),
            'all_sessions' => $sessions->all(),
            'search_q' => $search,
            'search_results' => $this->search($search, $articles, $rules, $sessions, $highlights),
        ], 200, self::HEADERS);
    }

    public function media(string $name)
    {
        $catalog = $this->catalog();
        abort_unless(in_array($name, $catalog['media'], true), 404);
        $disk = Storage::disk('local');
        $path = ArticleMedia::DIRECTORY.$name;
        abort_unless($disk->exists($path), 404);
        $mime = array_search(pathinfo($name, PATHINFO_EXTENSION), ArticleMedia::EXTENSIONS, true);

        return $disk->response($path, $name, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-cache']);
    }

    private function catalog(): array
    {
        $catalog = DB::table('compliance_public_catalogs')->where('key', 'active')->value('catalog');
        abort_if($catalog === null, 503);

        return json_decode($catalog, true, flags: JSON_THROW_ON_ERROR);
    }

    private function search(string $term, iterable $articles, iterable $rules, iterable $sessions, iterable $highlights): array
    {
        if (mb_strlen($term) < 2) {
            return [];
        }

        $results = [];
        foreach ([
            'article' => [$articles, 'article'], 'rule' => [$rules, 'rules'],
            'session' => [$sessions, 'curriculum'], 'compliance' => [$highlights, 'home'],
        ] as $type => [$rows, $page]) {
            foreach ($rows as $row) {
                $title = $row['title'];
                $body = $type === 'article'
                    ? trim(($row['summary'] ?? '').' '.html_entity_decode(strip_tags($row['content']), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                    : (string) ($row['description'] ?? '');
                $matchInTitle = mb_stripos($title, $term) !== false;
                if (!$matchInTitle && mb_stripos($body, $term) === false && mb_stripos($row['tags'] ?? '', $term) === false) {
                    continue;
                }
                $query = ['page' => $page];
                if ($type === 'article') {
                    $query['id'] = $row['id'];
                }
                $results[] = [
                    'source_type' => $type, 'title' => $title, 'body' => $body,
                    'url' => route('compliance.public.index', $query, false),
                    'title_match' => $matchInTitle, 'updated_at' => $row['updated_at'] ?? '',
                ];
            }
        }
        usort($results, fn ($left, $right) => ($right['title_match'] <=> $left['title_match']) ?: strcmp($right['updated_at'], $left['updated_at']));

        return array_slice($results, 0, 30);
    }
}
