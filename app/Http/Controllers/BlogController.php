<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Inertia\Inertia;
use Inertia\Response;

class BlogController extends Controller
{
    public function show(Post $post): Response
    {
        return Inertia::render('blog/show', [
            'post' => $post->only(['title', 'slug', 'body', 'published_at']),
        ]);
    }
}