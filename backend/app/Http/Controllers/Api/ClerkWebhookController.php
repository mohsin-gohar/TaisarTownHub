<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ClerkIdentityResolver;
use App\Support\ClerkWebhookVerifier;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClerkWebhookController extends Controller
{
    public function handle(Request $request, ClerkWebhookVerifier $verifier, ClerkIdentityResolver $resolver)
    {
        // Do not expose or persist Clerk events while the integration is
        // disabled, or in production without explicit owner approval.
        if (!config('clerk.enabled')
            || (app()->environment('production') && !config('clerk.allow_production', false))) {
            return response()->json(['success' => false, 'message' => 'Clerk integration is disabled.'], 404);
        }

        try {
            $payload = $verifier->verify($request);
        } catch (\Throwable $e) {
            Log::warning('Clerk webhook rejected.', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Invalid webhook.'], 400);
        }

        $svixId = trim((string) $request->header('svix-id', ''));
        $type = trim((string) ($payload['type'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $clerkUserId = trim((string) ($data['id'] ?? ''));
        $eventTimestamp = $this->eventTimestamp($payload, $request);

        if ($svixId === '' || $type === '') {
            return response()->json(['success' => false, 'message' => 'Invalid webhook payload.'], 400);
        }

        $eventRow = [
            'svix_id' => $svixId,
            'type' => $type,
            'clerk_user_id' => $clerkUserId !== '' ? $clerkUserId : null,
            'event_timestamp' => $eventTimestamp?->toDateTimeString(),
            'status' => 'received',
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            DB::table('clerk_webhook_events')->insert($eventRow);
        } catch (\Illuminate\Database\QueryException $e) {
            // Distinguish a genuine unique-key duplicate from other DB errors.
            $errorCode = $e->errorInfo[1] ?? null;
            $sqlState = $e->errorInfo[0] ?? null;
            $isDuplicate = ($sqlState === '23000' || $errorCode === 1062)
                && str_contains(strtolower($e->getMessage()), 'svix_id');
            if ($isDuplicate) {
                // Genuine duplicate: check if the original was already processed.
                $existing = DB::table('clerk_webhook_events')
                    ->where('svix_id', $svixId)
                    ->first();
                if ($existing && $existing->status === 'failed') {
                    // Allow retry of failed events: delete the failed row and re-insert.
                    DB::table('clerk_webhook_events')->where('svix_id', $svixId)->delete();
                    DB::table('clerk_webhook_events')->insert($eventRow);
                } else {
                    return response()->json(['success' => true, 'duplicate' => true]);
                }
            } else {
                // Real database error — do not pretend it's a duplicate.
                Log::error('Clerk webhook DB insert failed.', [
                    'svix_id' => $svixId,
                    'error' => $e->getMessage(),
                ]);
                return response()->json(['success' => false, 'message' => 'Webhook storage failed.'], 500);
            }
        }

        $lock = null;
        $lockAcquired = false;
        try {
            if ($clerkUserId !== '') {
                $lock = Cache::lock('clerk:webhook:user:' . hash('sha256', $clerkUserId), 30);
                $lockAcquired = (bool) $lock->get();
                if (!$lockAcquired) {
                    // Allow the sender to retry the same svix-id; do not poison
                    // the idempotency row as a duplicate.
                    DB::table('clerk_webhook_events')->where('svix_id', $svixId)->delete();
                    return response()->json(['success' => false, 'message' => 'Webhook processing busy.'], 503);
                }
            }

            $result = $this->process($type, $clerkUserId, $data, $eventTimestamp, $resolver);
            DB::table('clerk_webhook_events')->where('svix_id', $svixId)->update([
                'status' => $result['status'],
                'reason' => $result['reason'],
                'processed_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            DB::table('clerk_webhook_events')->where('svix_id', $svixId)->update([
                'status' => 'failed',
                'reason' => 'processing_error',
                'updated_at' => now(),
            ]);
            Log::error('Clerk webhook processing failed.', ['svix_id' => $svixId, 'type' => $type, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Webhook processing failed.'], 500);
        } finally {
            if ($lockAcquired && $lock) {
                $lock->release();
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * @return array{status:string,reason:string}
     */
    private function process(string $type, string $clerkUserId, array $data, ?CarbonInterface $eventTimestamp, ClerkIdentityResolver $resolver): array
    {
        if (!in_array($type, ['user.created', 'user.updated', 'user.deleted'], true)) {
            return ['status' => 'ignored', 'reason' => 'unsupported_event_type'];
        }

        if ($clerkUserId === '') {
            return ['status' => 'ignored', 'reason' => 'missing_clerk_user_id'];
        }

        // Out-of-order protection: ignore events older than the latest processed event for this Clerk user.
        $latestProcessed = DB::table('clerk_webhook_events')
            ->where('clerk_user_id', $clerkUserId)
            ->where('status', 'processed')
            ->whereNotNull('event_timestamp')
            ->orderByDesc('event_timestamp')
            ->value('event_timestamp');

        if ($latestProcessed && $eventTimestamp && $eventTimestamp->lessThanOrEqualTo(Carbon::parse($latestProcessed))) {
            return ['status' => 'ignored', 'reason' => 'stale_or_out_of_order'];
        }

        $user = \App\Models\User::query()->where('clerk_user_id', $clerkUserId)->first();

        if ($type === 'user.created') {
            // Never create local users automatically. Record for review/linking only.
            $resolver->resolve($clerkUserId, $data);
            return ['status' => 'processed', 'reason' => $user ? 'already_linked' : 'recorded_for_review'];
        }

        if ($type === 'user.deleted') {
            if (!$user) {
                $resolver->resolve($clerkUserId, $data);
                return ['status' => 'processed', 'reason' => 'no_local_link'];
            }

            // Preserve local user record, roles, permissions, memberships and
            // independent Sanctum auth. Revoke only the Clerk identity mapping.
            $user->forceFill([
                'clerk_user_id' => null,
                'clerk_linked_at' => null,
            ])->save();

            // Clear stale linked rows; keep history but mark revoked.
            \App\Models\ClerkIdentityLink::where('clerk_user_id', $clerkUserId)
                ->where('status', 'linked')
                ->update(['status' => 'revoked', 'reason' => 'clerk_user_deleted', 'updated_at' => now()]);

            $email = $this->primaryEmail($data);

            \App\Models\ClerkIdentityLink::insertOrIgnore([
                'clerk_user_id' => $clerkUserId,
                'email' => $email,
                'local_user_id' => $user->id,
                'status' => 'revoked',
                'reason' => 'clerk_user_deleted',
                'idempotency_key' => 'clerk-webhook-deleted:' . sha1($clerkUserId) . ':' . sha1((string) optional($eventTimestamp)->timestamp),
                'metadata' => json_encode(['event' => 'user.deleted'], JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['status' => 'processed', 'reason' => 'local_link_revoked_user_preserved'];
        }

        // user.updated
        if (!$user) {
            $resolver->resolve($clerkUserId, $data);
            return ['status' => 'processed', 'reason' => 'unlinked_user_recorded_for_review'];
        }

        // Never restore deleted/blocked/revoked identities.
        if (in_array($user->status, ['suspended', 'inactive', 'rejected'], true)) {
            return ['status' => 'ignored', 'reason' => 'local_user_blocked_or_revoked'];
        }

        // Safe, minimal sync only. No roles/permissions/memberships/tenant ownership changes.
        $updates = [];
        $email = $this->primaryEmail($data);
        if ($email && strcasecmp($user->email, $email) !== 0) {
            $conflict = \App\Models\User::query()->whereRaw('LOWER(email) = ?', [strtolower($email)])->where('id', '!=', $user->id)->exists();
            $verified = (bool) $this->primaryEmailVerified($data);
            if (!$conflict && $verified) {
                $updates['email'] = $email;
            }
        }

        $name = trim((string) (($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')));
        if ($name !== '' && $name !== $user->name) {
            $updates['name'] = $name;
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }

        return ['status' => 'processed', 'reason' => $updates !== [] ? 'safe_profile_synced' : 'no_safe_changes'];
    }

    private function eventTimestamp(array $payload, Request $request): ?CarbonInterface
    {
        $ts = $payload['timestamp'] ?? $payload['data']['updated_at'] ?? $payload['data']['created_at'] ?? null;
        if (is_numeric($ts)) {
            $num = (int) $ts;
            if ($num > 20000000000) {
                $num = intdiv($num, 1000);
            }
            return Carbon::createFromTimestampUTC($num);
        }
        $svixTs = $request->header('svix-timestamp');
        if (is_numeric($svixTs)) {
            return Carbon::createFromTimestampUTC((int) $svixTs);
        }
        return null;
    }

    private function primaryEmail(array $data): ?string
    {
        $addresses = is_array($data['email_addresses'] ?? null) ? $data['email_addresses'] : [];
        $primaryId = $data['primary_email_address_id'] ?? null;
        foreach ($addresses as $addr) {
            if (!is_array($addr)) continue;
            if ($primaryId && ($addr['id'] ?? null) === $primaryId && is_string($addr['email_address'] ?? null)) {
                return strtolower(trim($addr['email_address']));
            }
        }
        $first = $addresses[0]['email_address'] ?? null;
        return is_string($first) ? strtolower(trim($first)) : null;
    }

    private function primaryEmailVerified(array $data): bool
    {
        $addresses = is_array($data['email_addresses'] ?? null) ? $data['email_addresses'] : [];
        $primaryId = $data['primary_email_address_id'] ?? null;
        foreach ($addresses as $addr) {
            if (!is_array($addr)) continue;
            $isPrimary = !$primaryId || ($addr['id'] ?? null) === $primaryId;
            if ($isPrimary) {
                $verification = $addr['verification'] ?? [];
                return is_array($verification) && ($verification['status'] ?? null) === 'verified';
            }
        }
        return false;
    }
}
