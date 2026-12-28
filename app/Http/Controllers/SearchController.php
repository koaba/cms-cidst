<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Models\Article;
use App\Models\Page;
use App\Support\Like;

class SearchController extends Controller
{
    public function index(SearchRequest $request)
    {
        $query = $request->term();

        $articles = collect();
        $pages = collect();

        if ($query !== '') {
            $articles = Like::contains(Article::query()->publiclyVisible(), 'title', $query)
                ->latest('published_at')
                ->limit(20)
                ->get();

            $pages = Like::contains(Page::query()->publiclyVisible(), 'title', $query)
                ->limit(20)
                ->get();
        }

        return view('public.search.index', [
            'query' => $query,
            'articles' => $articles,
            'pages' => $pages,
        ]);
    }
}
