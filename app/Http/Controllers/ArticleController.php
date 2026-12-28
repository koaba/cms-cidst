<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;

class ArticleController extends Controller
{
    public function index()
    {
        $articles = Article::listed()
            ->with(['categories', 'user', 'coverMedia'])
            ->orderByDesc('published_at')
            ->paginate(9);

        return view('public.articles.index', compact('articles'));
    }

    public function show(Article $article)
    {
        if (! $article->is_published || $article->published_at > now()) {
            abort(404);
        }

        $article->load(['categories', 'user', 'media', 'diaporamas.media', 'videos']);

        return view('public.articles.show', compact('article'));
    }

    public function byCategory(Category $category)
    {
        $articles = $category->articles()
            ->listed()
            ->with(['categories', 'user', 'coverMedia'])
            ->orderByDesc('published_at')
            ->paginate(9);

        return view('public.articles.index', compact('articles', 'category'));
    }
}
