<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClerkIdentityLink;
use App\Models\User;
use App\Support\ClerkIdentityResolver;
use Illuminate\Http\Request;

/**
 * Administrator review queue for Clerk identities.
 *
 * Clerk identities are never auto-provisioned or merged by email. A platform
 * administrator reviews the recorded candidates and explicitly links (or
 * revokes) an identity. Every action is permission-gated and audited.
 */
class ClerkIdentityController extends Controller
{
    use AuthorizesApi;

    public function __construct(private readonly ClerkIdentityResolver $resolver)
    {
    }

    /**
     * GET /api/admin/clerk-identities?status=pending_review
     */
    public function index(Request $request)
    {
        $this->requirePermission($request, 'admin.manage_users');

        $request->validate([
            'status' => 'nullable|in:pending_review,linked,conflict,revoked,rejected',
            'clerk_user_id' => 'nullable|string|max:191',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = ClerkIdentityLink::query()
            ->with(['localUser:id,name,email,role,status', 'resolver:id,name,email'])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('clerk_user_id')) {
            $query->where('clerk_user_id', (string) $request->query('clerk_user_id'));
        }

        $page = $query->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'success' => true,
            'links' => $page->items(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
            'counts' => ClerkIdentityLink::query()
                ->selectRaw('status, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status'),
        ]);
    }

    /**
     * POST /api/admin/clerk-identities/link
     */
    public function link(Request $request)
    {
        $this->requirePermission($request, 'admin.manage_users');

        $data = $request->validate([
            'clerk_user_id' => 'required|string|max:191',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $clerkUserId = trim((string) $data['clerk_user_id']);
        $userId = (int) $data['user_id'];

        if (!$this->resolver->link($clerkUserId, $userId, (int) $request->user()->id)) {
            return response()->json([
                'success' => false,
                'message' => 'That Clerk identity could not be linked. It may already belong to a different account.',
            ], 422);
        }

        $this->writeAudit(
            $request,
            'clerk_identity.link',
            'user:' . $userId,
            'Clerk identity linked to local user.',
            [
                'entity_type' => 'user',
                'entity_id' => (string) $userId,
                'metadata' => ['clerk_user_id' => $clerkUserId],
            ]
        );

        return response()->json(['success' => true]);
    }

    /**
     * POST /api/admin/clerk-identities/revoke
     */
    public function revoke(Request $request)
    {
        $this->requirePermission($request, 'admin.manage_users');

        $data = $request->validate([
            'clerk_user_id' => 'required|string|max:191',
        ]);

        $clerkUserId = trim((string) $data['clerk_user_id']);

        if (!$this->resolver->revoke($clerkUserId)) {
            return response()->json([
                'success' => false,
                'message' => 'No linked local account uses that Clerk identity.',
            ], 404);
        }

        $this->writeAudit(
            $request,
            'clerk_identity.revoke',
            'clerk:' . $clerkUserId,
            'Clerk identity unlinked from local user; local account preserved.',
            [
                'entity_type' => 'clerk_identity',
                'entity_id' => $clerkUserId,
                'metadata' => ['clerk_user_id' => $clerkUserId],
            ]
        );

        return response()->json(['success' => true]);
    }

    /**
     * GET /api/admin/clerk-identities/candidates?email=...&clerk_user_id=...
     *
     * Read-only helper for the linking dialog: lists local users that could be
     * linked, without ever performing an automatic match.
     */
    public function candidates(Request $request)
    {
        $this->requirePermission($request, 'admin.manage_users');

        $request->validate([
            'email' => 'nullable|email|max:191',
            'search' => 'nullable|string|max:191',
        ]);

        $query = User::query()
            ->select(['id', 'name', 'email', 'role', 'status', 'clerk_user_id'])
            ->orderBy('name')
            ->limit(50);

        if ($request->filled('email')) {
            $query->whereRaw('LOWER(email) = ?', [strtolower((string) $request->query('email'))]);
        }
        if ($request->filled('search')) {
            $term = '%' . addcslashes((string) $request->query('search'), '%_\\') . '%';
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'like', $term)->orWhere('email', 'like', $term);
            });
        }

        return response()->json([
            'success' => true,
            'users' => $query->get(),
        ]);
    }
}
