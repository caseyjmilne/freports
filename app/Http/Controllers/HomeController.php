<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('welcome', [
            'posts' => Post::latest('published_at')
                ->take(5)
                ->get(['title', 'slug', 'published_at']),
        ]);
    }
}