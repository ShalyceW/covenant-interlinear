<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\ReaderPresenter;
use Illuminate\Contracts\View\View;

class PrintController extends Controller
{
    public function show(Book $book, int $chapter, ReaderPresenter $reader): View
    {
        $selected = $book->chapters()->published()->where('number', $chapter)->firstOrFail();
        $selected->load('passages.hebrewWords.lemma');

        return view('print.chapter', ['book' => $book, 'chapter' => $selected, 'reader' => $reader]);
    }
}
