<?php

namespace App\Http\Controllers;

use App\Models\Community;
use App\Models\CommunityInvite;
use App\Support\SafeSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CommunityInviteController extends Controller
{
    public function store(Request $request, Community $community): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageInvites', $community);

        if (! SafeSchema::hasTable('community_invites')) {
            $msg = 'Fitur tautan undangan belum aktif di database. Jalankan php artisan migrate terlebih dahulu.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 503)
                : back()->with('error', $msg);
        }

        if ($community->isClosed()) {
            $msg = "Komunitas c/{$community->name} sedang ditutup oleh Administrator.";
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $validated = $request->validate([
            'expiry' => ['nullable', 'in:1d,7d,30d,never'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ], [
            'expiry.in' => 'Pilihan masa berlaku tidak valid.',
            'max_uses.integer' => 'Batas penggunaan harus berupa angka.',
            'max_uses.min' => 'Batas penggunaan minimal 1 kali.',
            'max_uses.max' => 'Batas penggunaan maksimal 1000 kali.',
        ]);

        $expiryOption = $validated['expiry'] ?? '7d';
        $expiresAt = match ($expiryOption) {
            '1d' => now()->addDay(),
            '7d' => now()->addDays(7),
            '30d' => now()->addDays(30),
            default => null,
        };

        $invite = DB::transaction(function () use ($community, $expiresAt, $validated) {
            $community->invites()
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return $community->invites()->create([
                'created_by' => Auth::id(),
                'token' => CommunityInvite::generateToken(),
                'expires_at' => $expiresAt,
                'max_uses' => $validated['max_uses'] ?? null,
            ]);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Tautan undangan baru berhasil dibuat.',
                'invite' => [
                    'id' => $invite->id,
                    'token' => $invite->token,
                    'url' => $invite->url,
                    'expires_at' => $invite->expires_at?->toIso8601String(),
                    'expires_label' => $invite->expires_at
                        ? 'Berlaku s.d. ' . $invite->expires_at->format('d M Y, H:i')
                        : 'Tanpa batas waktu',
                    'max_uses' => $invite->max_uses,
                    'uses_count' => $invite->uses_count,
                ],
            ]);
        }

        return back()->with('success', 'Tautan undangan baru berhasil dibuat.');
    }

    public function destroy(Request $request, Community $community, CommunityInvite $invite): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageInvites', $community);

        if ((int) $invite->community_id !== (int) $community->id) {
            abort(404);
        }

        if ($invite->revoked_at === null) {
            $invite->update(['revoked_at' => now()]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Tautan undangan berhasil dinonaktifkan.',
            ]);
        }

        return back()->with('success', 'Tautan undangan berhasil dinonaktifkan.');
    }

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        if (! SafeSchema::hasTable('community_invites')) {
            return response()->view('communities.invite', [
                'invite' => null,
                'community' => null,
                'invalidReason' => 'Fitur tautan undangan belum aktif di database.',
            ], 404);
        }

        $invite = CommunityInvite::with([
            'community' => fn ($q) => $q->withCount('members'),
        ])->where('token', $token)->first();

        if (! $invite || ! $invite->community) {
            return response()->view('communities.invite', [
                'invite' => null,
                'community' => null,
                'invalidReason' => 'Tautan undangan tidak ditemukan atau sudah tidak berlaku.',
            ], 404);
        }

        $community = $invite->community;
        $user = $request->user();

        if ($user && $community->isMember($user)) {
            return redirect()->route('communities.show', $community->name)
                ->with('success', "Kamu sudah menjadi anggota c/{$community->name}.");
        }

        if ($community->isClosed()) {
            return response()->view('communities.invite', [
                'invite' => $invite,
                'community' => $community,
                'invalidReason' => "Komunitas c/{$community->name} sedang ditutup oleh Administrator.",
            ], 403);
        }

        if (! $invite->isValid()) {
            $reason = match (true) {
                $invite->isRevoked() => 'Tautan undangan ini telah dicabut oleh pengelola komunitas.',
                $invite->isExpired() => 'Tautan undangan ini sudah melewati masa berlaku.',
                $invite->isExhausted() => 'Batas penggunaan tautan undangan ini sudah penuh.',
                default => 'Tautan undangan tidak lagi valid.',
            };

            return response()->view('communities.invite', [
                'invite' => $invite,
                'community' => $community,
                'invalidReason' => $reason,
            ], 410);
        }

        if (! $user) {
            $request->session()->put('url.intended', route('communities.invites.show', $invite->token));
        }

        return response()->view('communities.invite', [
            'invite' => $invite,
            'community' => $community,
            'invalidReason' => null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        if (! SafeSchema::hasTable('community_invites')) {
            return redirect()->route('communities.index')
                ->with('error', 'Fitur tautan undangan belum aktif di database.');
        }

        $user = $request->user();

        $outcome = DB::transaction(function () use ($token, $user) {
            $invite = CommunityInvite::where('token', $token)
                ->lockForUpdate()
                ->first();

            if (! $invite || ! $invite->community) {
                return ['status' => 'missing'];
            }

            $community = $invite->community;

            if ($community->isClosed()) {
                return [
                    'status' => 'closed',
                    'community' => $community,
                ];
            }

            if ($community->isMember($user)) {
                return [
                    'status' => 'already_member',
                    'community' => $community,
                ];
            }

            if (! $invite->isValid()) {
                return [
                    'status' => 'invalid',
                    'community' => $community,
                ];
            }

            $community->members()->attach($user->id, ['role' => 'member']);
            $invite->increment('uses_count');

            return [
                'status' => 'joined',
                'community' => $community,
            ];
        });

        return match ($outcome['status']) {
            'missing' => redirect()->route('communities.invites.show', $token),
            'closed' => redirect()->route('communities.invites.show', $token)
                ->with('error', "Komunitas c/{$outcome['community']->name} sedang ditutup oleh Administrator."),
            'invalid' => redirect()->route('communities.invites.show', $token)
                ->with('error', 'Tautan undangan sudah tidak berlaku.'),
            'already_member' => redirect()->route('communities.show', $outcome['community']->name)
                ->with('success', "Kamu sudah menjadi anggota c/{$outcome['community']->name}."),
            'joined' => redirect()->route('communities.show', $outcome['community']->name)
                ->with('success', "Kamu berhasil bergabung dengan c/{$outcome['community']->name}!"),
        };
    }
}
