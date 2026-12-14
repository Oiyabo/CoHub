<?php

use App\Http\Controllers\PollController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostVideoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Route modul Postingan, Feed & Polling
|--------------------------------------------------------------------------
| Dimuat dari routes/web.php lewat satu baris:
|     require __DIR__.'/posts.php';
*/

// Publik (Guest boleh baca)
Route::get('/feed', [PostController::class, 'feed'])->name('posts.feed');
Route::get('/feed/order', [PostController::class, 'order'])->name('posts.feed.order');
Route::get('/posts/{post}', [PostController::class, 'show'])
    ->whereNumber('post')
    ->name('posts.show');
Route::get('/posts/{post}/poll', [PollController::class, 'show'])
    ->whereNumber('post')
    ->name('posts.poll.show');
Route::get('/polls/{poll}/voters', [PollController::class, 'voters'])
    ->whereNumber('poll')
    ->name('polls.voters');

// Wajib login
Route::middleware('auth')->group(function () {
    // Route Draft
    Route::get('/posts/drafts', [PostController::class, 'drafts'])
        ->name('posts.drafts');

    Route::post('/posts/drafts', [PostController::class, 'saveDraft'])
        ->name('posts.drafts.store');
    // Route Video Upload (Backblaze B2 Presigned)
    Route::post('/posts/video/presign', [PostVideoController::class, 'presign'])
        ->middleware('throttle:30,1')
        ->name('posts.video.presign');
    Route::post('/posts/video/discard', [PostVideoController::class, 'discard'])
        ->middleware('throttle:30,1')
        ->name('posts.video.discard');

    // Route Postingan
    Route::post('/posts', [PostController::class, 'store'])
        ->name('posts.store');
    Route::get('/posts/{post}/edit', [PostController::class, 'edit'])
        ->whereNumber('post')
        ->name('posts.edit');
    Route::patch('/posts/{post}', [PostController::class, 'update'])
        ->whereNumber('post')
        ->name('posts.update');
    Route::delete('/posts/{post}', [PostController::class, 'destroy'])
        ->whereNumber('post')
        ->name('posts.destroy');

    Route::post('/posts/{post}/poll', [PollController::class, 'store'])
        ->whereNumber('post')
        ->name('posts.poll.store');
    Route::post('/polls/{poll}/vote', [PollController::class, 'vote'])
        ->whereNumber('poll')
        ->name('polls.vote');
    Route::post('/polls/{poll}/toggle-close', [PollController::class, 'toggleClose'])
        ->whereNumber('poll')
        ->name('polls.toggle-close');
});