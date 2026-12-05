import React, { useCallback, useEffect, useState } from 'react';
import { ShieldCheck, RefreshCw, Link2, Unlink, Search } from 'lucide-react';
import { api } from '../../services/api';
import { useApp } from '../../context/AppContext';

type ClerkLink = {
  id: string;
  clerk_user_id: string;
  email?: string | null;
  local_user_id?: number | null;
  status: 'pending_review' | 'linked' | 'conflict' | 'revoked' | 'rejected' | string;
  reason?: string | null;
  localUser?: { id: number; name: string; email: string; role: string; status: string } | null;
  resolver?: { id: number; name: string; email: string } | null;
  created_at?: string;
  updated_at?: string;
};

type Candidate = { id: number; name: string; email: string; role: string; status: string; clerk_user_id?: string | null };

/**
 * Platform-admin Clerk identity review queue.
 * Backend routes are admin.manage_users; no auto-merge, no email-only link,
 * no privilege escalation. Local Sanctum accounts are preserved.
 */
export const AdminClerkIdentities: React.FC = () => {
  const { showToast, confirmAction } = useApp();
  const [links, setLinks] = useState<ClerkLink[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [status, setStatus] = useState<string>('pending_review');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [busyId, setBusyId] = useState<string | null>(null);

  // Link dialog state
  const [linking, setLinking] = useState<ClerkLink | null>(null);
  const [candidateSearch, setCandidateSearch] = useState('');
  const [candidates, setCandidates] = useState<Candidate[]>([]);
  const [selectedUserId, setSelectedUserId] = useState<string>('');
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    const body = await api.getAdminClerkIdentities(status ? { status } : {});
    setLoading(false);
    if (!body || body.success === false) {
      setLinks([]);
      setError('Could not load Clerk identity queue. `admin.manage_users` required.');
      return;
    }
    setLinks(Array.isArray(body.links) ? body.links : []);
    setCounts(body.counts || {});
  }, [status]);

  useEffect(() => { void load(); }, [load]);

  const loadCandidates = async (search: string) => {
    const body = await api.getAdminClerkIdentityCandidates(search ? { search } : {});
    setCandidates(Array.isArray(body?.users) ? body.users : []);
  };

  const openLink = async (link: ClerkLink) => {
    setLinking(link);
    setCandidateSearch(link.email || '');
    setSelectedUserId(link.local_user_id ? String(link.local_user_id) : '');
    await loadCandidates(link.email || '');
  };

  const handleLink = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!linking || !selectedUserId) {
      showToast('error', 'Choose a local user to link.');
      return;
    }
    setSaving(true);
    const res = await api.linkAdminClerkIdentity({
      clerk_user_id: linking.clerk_user_id,
      user_id: Number(selectedUserId),
    });
    setSaving(false);
    if (!res.ok) {
      showToast('error', res.body?.message || 'Could not link Clerk identity.');
      return;
    }
    showToast('success', 'Clerk identity linked to local account.');
    setLinking(null);
    await load();
  };

  const handleRevoke = async (link: ClerkLink) => {
    const confirmed = await confirmAction(
      `Unlink Clerk identity ${link.clerk_user_id} from local account? The local account and Sanctum login are preserved; re-linking requires review.`,
      { title: 'Revoke Clerk identity', confirmLabel: 'Unlink' }
    );
    if (!confirmed) return;
    setBusyId(link.clerk_user_id);
    const res = await api.revokeAdminClerkIdentity(link.clerk_user_id);
    setBusyId(null);
    if (!res.ok) {
      showToast('error', res.body?.message || 'Could not revoke Clerk identity.');
      return;
    }
    showToast('success', 'Clerk identity unlinked; local account preserved.');
    await load();
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div className="space-y-1">
          <h2 className="font-serif-luxury text-2xl font-bold text-white flex items-center gap-2">
            <ShieldCheck className="w-5 h-5 text-[#E7C878]" /> Clerk identity review
          </h2>
          <p className="text-sm text-slate-400">
            Explicit admin linking only. No automatic account merge by email. Sanctum remains valid; local users/roles/memberships are preserved. `admin.manage_users` enforced by the API.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <select
            value={status}
            onChange={(e) => setStatus(e.target.value)}
            className="rounded-lg border border-slate-700 bg-[#0B1220] px-3 py-2 text-sm text-white"
          >
            <option value="">All statuses</option>
            {['pending_review', 'linked', 'conflict', 'revoked', 'rejected'].map((s) => <option key={s} value={s}>{s}</option>)}
          </select>
          <button onClick={() => void load()} className="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-[#E7C878] hover:bg-[#F3C464] text-[#0B1220] font-semibold text-sm">
            <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin' : ''}`} /> Refresh
          </button>
        </div>
      </div>

      <div className="flex flex-wrap gap-2 text-xs text-slate-400">
        {Object.entries(counts).map(([k, v]) => (
          <span key={k} className="rounded-full border border-slate-700 px-2.5 py-1">{k}: {v}</span>
        ))}
      </div>

      {error && <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200">{error}</div>}

      <div className="rounded-2xl border border-slate-800 bg-[#0B1220] overflow-hidden">
        {loading ? (
          <div className="p-10 text-center text-slate-400">Loading Clerk identities…</div>
        ) : links.length === 0 ? (
          <div className="p-10 text-center text-slate-400">No Clerk identity records for this filter.</div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-[#07141E] text-slate-400 text-xs uppercase tracking-wide">
                <tr>
                  <th className="px-4 py-3">Clerk user</th>
                  <th className="px-4 py-3">Email</th>
                  <th className="px-4 py-3">Local user</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Reason</th>
                  <th className="px-4 py-3">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800">
                {links.map((link) => (
                  <tr key={link.id} className="hover:bg-white/[0.02]">
                    <td className="px-4 py-3 font-mono text-xs text-slate-200">{link.clerk_user_id}</td>
                    <td className="px-4 py-3 text-slate-300">{link.email || '—'}</td>
                    <td className="px-4 py-3 text-slate-300">
                      {link.localUser ? `${link.localUser.name} <${link.localUser.email}> (${link.localUser.role}/${link.localUser.status})` : link.local_user_id ? `user ${link.local_user_id}` : '—'}
                    </td>
                    <td className="px-4 py-3 text-slate-300">{link.status}</td>
                    <td className="px-4 py-3 text-xs text-slate-400">{link.reason || '—'}</td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-2">
                        {link.status !== 'linked' && (
                          <button onClick={() => void openLink(link)} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                            <Link2 className="w-3.5 h-3.5" /> Link
                          </button>
                        )}
                        {(link.status === 'linked' || link.local_user_id) && (
                          <button onClick={() => void handleRevoke(link)} disabled={busyId === link.clerk_user_id} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30 disabled:opacity-40">
                            <Unlink className="w-3.5 h-3.5" /> Revoke
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {linking && (
        <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4" role="dialog" aria-modal="true">
          <form onSubmit={handleLink} className="w-full max-w-lg rounded-2xl border border-slate-700 bg-[#0B1220] p-5 space-y-4">
            <h3 className="font-semibold text-white">Link Clerk identity</h3>
            <p className="text-xs text-slate-400 font-mono break-all">{linking.clerk_user_id}</p>
            <div className="flex items-center gap-2">
              <Search className="w-4 h-4 text-slate-500" />
              <input
                value={candidateSearch}
                onChange={(e) => setCandidateSearch(e.target.value)}
                placeholder="Search local users by name/email"
                className="w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white text-sm"
              />
              <button type="button" onClick={() => void loadCandidates(candidateSearch)} className="px-3 py-2 rounded-lg bg-slate-800 text-slate-200 text-xs">Search</button>
            </div>
            <select value={selectedUserId} onChange={(e) => setSelectedUserId(e.target.value)} className="w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white text-sm">
              <option value="">Choose local user…</option>
              {candidates.map((c) => <option key={c.id} value={String(c.id)}>{c.name} &lt;{c.email}&gt; ({c.role}/{c.status})</option>)}
            </select>
            <p className="text-xs text-amber-300">Manual review. No email-only auto-merge. Local account/roles/memberships not changed by linking.</p>
            <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setLinking(null)} className="px-4 py-2 rounded-lg bg-slate-800 text-slate-200 text-sm">Cancel</button>
              <button type="submit" disabled={saving || !selectedUserId} className="px-4 py-2 rounded-lg bg-emerald-500 text-[#0B1220] font-semibold text-sm disabled:opacity-50">{saving ? 'Linking…' : 'Link identity'}</button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
};
