<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\MediaCitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicContentController extends Controller
{
    public function faq(Request $request): Response
    {
        $category = $request->query('category');

        $query = Faq::query()->active()->orderBy('sort_order')->orderBy('id');

        if ($category) {
            $query->where('category', $category);
        }

        return Inertia::render('faq', [
            'faqs' => $query->get()->all(),
            'categories' => Faq::query()->where('is_active', true)->distinct()->orderBy('category')->pluck('category')->all(),
            'activeCategory' => $category,
            'media' => MediaCitation::query()->active()->orderByDesc('published_at')->limit(6)->get()->all(),
        ]);
    }
}
