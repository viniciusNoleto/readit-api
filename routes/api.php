<?php

use App\Base\Traits\Response;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Catalog\BookController;
use App\Http\Controllers\Catalog\ReviewController;
use App\Http\Controllers\Conversation\CommentController;
use App\Http\Controllers\Conversation\NotificationController;
use App\Http\Controllers\Conversation\TopicController;
use App\Http\Controllers\Reading\BookNoteController;
use App\Http\Controllers\Reading\ReadingGoalController;
use App\Http\Controllers\Reading\ReadingLogController;
use App\Http\Controllers\Reading\ShelfController;
use App\Http\Controllers\User\UserController;
use Illuminate\Support\Facades\Route;

// Uma seção por recurso. Leituras do catálogo, das avaliações, dos perfis e dos tópicos são públicas; o resto exige
// sessão (`auth`). Escritas de conteúdo têm rate limit por sessão e IP (`throttle:writes`); o catálogo (criar, editar e
// excluir livros) é só de admin (`admin`, 403 para usuário comum). Limites em `AppServiceProvider::configureRateLimiting` (→ 429).

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register')->name('auth.register');
    Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::prefix('token')->group(function () {
        Route::post('refresh', [AuthController::class, 'refreshToken'])->middleware('throttle:refresh')->name('auth.token.refresh');
    });

    Route::middleware('auth')->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('password', [AuthController::class, 'changePassword'])->middleware('throttle:password')->name('auth.password');
        // Foto do perfil: remover não envia arquivo (sem rate limit de escrita de conteúdo).
        Route::post('avatar', [AuthController::class, 'updateAvatar'])->middleware('throttle:writes')->name('auth.avatar.update');
        Route::delete('avatar', [AuthController::class, 'deleteAvatar'])->name('auth.avatar.destroy');
    });
});

Route::prefix('books')->group(function () {
    Route::get('', [BookController::class, 'index'])->name('books.index');
    Route::get('popular', [BookController::class, 'popular'])->name('books.popular');
    // Catálogo curado: só admin adiciona, edita e exclui livros (usuário comum → 403).
    Route::post('', [BookController::class, 'store'])->middleware(['auth', 'admin', 'throttle:writes'])->name('books.store');

    Route::prefix('{book_id}')->group(function () {
        Route::get('', [BookController::class, 'show'])->name('books.show');
        Route::put('', [BookController::class, 'update'])->middleware(['auth', 'admin'])->name('books.update');
        Route::delete('', [BookController::class, 'destroy'])->middleware(['auth', 'admin'])->name('books.destroy');

        Route::get('topics', [TopicController::class, 'byBook'])->name('books.topics.index');

        Route::prefix('reviews')->group(function () {
            Route::get('', [ReviewController::class, 'index'])->name('books.reviews.index');
            Route::get('mine', [ReviewController::class, 'mine'])->middleware('auth')->name('books.reviews.mine');
            Route::post('', [ReviewController::class, 'store'])->middleware(['auth', 'throttle:writes'])->name('books.reviews.store');
        });

        // Estante (lendo, quero ler, lido: uma prateleira por livro) e anotações privadas do leitor sobre o livro.
        Route::middleware('auth')->group(function () {
            Route::prefix('shelf')->group(function () {
                Route::get('', [ShelfController::class, 'mine'])->name('books.shelf.show');
                Route::put('', [ShelfController::class, 'update'])->name('books.shelf.update');
                Route::delete('', [ShelfController::class, 'destroy'])->name('books.shelf.destroy');
            });

            Route::prefix('note')->group(function () {
                Route::get('', [BookNoteController::class, 'show'])->name('books.note.show');
                Route::put('', [BookNoteController::class, 'update'])->middleware('throttle:writes')->name('books.note.update');
            });
        });
    });
});

Route::prefix('reviews/{review_id}')->middleware('auth')->group(function () {
    Route::put('', [ReviewController::class, 'update'])->name('reviews.update');
    Route::delete('', [ReviewController::class, 'destroy'])->name('reviews.destroy');
});

Route::prefix('users/{user_id}')->group(function () {
    Route::get('', [UserController::class, 'show'])->name('users.show');
    Route::get('reviews', [UserController::class, 'reviews'])->name('users.reviews');
    Route::get('shelf', [ShelfController::class, 'byUser'])->name('users.shelf');
    Route::get('avatar', [UserController::class, 'avatar'])->name('users.avatar');
});

Route::prefix('topics')->group(function () {
    Route::get('', [TopicController::class, 'index'])->name('topics.index');
    Route::get('popular', [TopicController::class, 'popular'])->name('topics.popular');
    Route::post('', [TopicController::class, 'store'])->middleware(['auth', 'throttle:writes'])->name('topics.store');

    Route::prefix('{topic_id}')->group(function () {
        Route::get('', [TopicController::class, 'show'])->name('topics.show');
        Route::get('replies', [TopicController::class, 'replies'])->name('topics.replies');

        Route::prefix('comments')->group(function () {
            Route::post('', [CommentController::class, 'store'])->middleware(['auth', 'throttle:writes'])->name('topics.comments.store');
            Route::get('{comment_id}', [TopicController::class, 'showComment'])->name('topics.comments.show');
            Route::delete('{comment_id}', [CommentController::class, 'destroy'])->middleware('auth')->name('topics.comments.destroy');
        });
    });
});

Route::middleware('auth')->group(function () {
    // Diário de leitura: pessoal, só o próprio leitor vê e apaga.
    Route::prefix('reading-logs')->group(function () {
        Route::get('', [ReadingLogController::class, 'index'])->name('reading-logs.index');
        Route::post('', [ReadingLogController::class, 'store'])->middleware('throttle:writes')->name('reading-logs.store');
        Route::delete('{reading_log_id}', [ReadingLogController::class, 'destroy'])->name('reading-logs.destroy');
    });

    // Meta de leitura: uma por leitor (diária, semanal ou mensal), em versões que valem de um dia em diante;
    // o progresso o app soma do diário.
    Route::prefix('reading-goal')->group(function () {
        Route::get('', [ReadingGoalController::class, 'show'])->name('reading-goal.show');
        Route::put('', [ReadingGoalController::class, 'update'])->middleware('throttle:writes')->name('reading-goal.update');
        Route::delete('', [ReadingGoalController::class, 'destroy'])->name('reading-goal.destroy');
    });

    Route::prefix('notifications')->group(function () {
        Route::get('', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('{notification_id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    });
});

// Fora do `auth`: rota inexistente é 404 com ou sem token (dentro do grupo, sem token virava 401).
Route::fallback(fn() => Response::errorResponse('messages.not_found', 404));
