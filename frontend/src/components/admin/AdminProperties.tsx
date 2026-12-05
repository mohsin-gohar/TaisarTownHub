import React, { useEffect, useMemo, useState } from 'react';
import { Eye, EyeOff, RefreshCw, ExternalLink, ShieldCheck, AlertCircle, Home, Plus, Trash2, Pencil } from 'lucide-react';
import { api } from '../../services/api';
import { useApp } from '../../context/AppContext';
import { withBase } from '../../config/basePath';
import type { PropertyType, PropertyStatus, Property } from '../../types';

type Listing = {
  id: string;
  title?: string;
  location?: string;
  sector?: string;
  block?: string;
  pricePKR?: number;
  formattedPrice?: string;
  type?: string;
  listing_purpose?: string;
  approval_status?: string;
  visibility?: string;
  isFeatured?: boolean;
  status?: string;
  phase?: string;
  sizeSqYards?: number;
  description?: string;
  streetNumber?: string;
  plotNumber?: string;
  fileNumber?: string;
  contactPerson?: string;
  contactPhone?: string;
  contactWhatsApp?: string;
  published_at?: string | null;
  expires_at?: string | null;
  images?: string[];
};

const formatPrice = (p?: number, formatted?: string) => {
  if (formatted) return formatted;
  if (!p) return '—';
  if (p >= 10000000) return `PKR ${(p / 10000000).toFixed(2)} Crore`;
  if (p >= 100000) return `PKR ${(p / 100000).toFixed(2)} Lac`;
  return `PKR ${p.toLocaleString()}`;
};

export const AdminProperties: React.FC = () => {
  const { showToast, confirmAction, addProperty, updateProperty, deleteProperty } = useApp();
  const [listings, setListings] = useState<Listing[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [busyId, setBusyId] = useState<string | null>(null);

  // Add/edit listing form (canonical write path -> PropertyController POST/PATCH /properties).
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const emptyForm = {
    title: '', description: '', pricePKR: '', phase: 'Phase 1', sector: '', block: '',
    streetNumber: '', plotNumber: '', fileNumber: '', sizeSqYards: '', type: 'Residential Plot',
    status: 'Available', contactPerson: '', contactPhone: '', contactWhatsApp: '',
    purposeNote: '', location: '',
  };
  const [form, setForm] = useState({ ...emptyForm });
  const setField = (key: keyof typeof emptyForm, value: string) => setForm((prev) => ({ ...prev, [key]: value }));

  const PHASES = ['Phase 1', 'Phase 2', 'Phase 3'] as const;
  const TYPES: PropertyType[] = ['Residential Plot', 'Commercial Plot', 'House / Villa', 'Apartment', 'Commercial Shop', 'Farmhouse'];
  const STATUSES: PropertyStatus[] = ['Available', 'Reserved', 'Under Negotiation', 'Under Deal', 'Sold', 'On Hold', 'Cancelled'];

  const load = async () => {
    setLoading(true);
    setError('');
    const data = await api.getProperties({ scope: 'agency', per_page: 200 });
    setLoading(false);
    if (!Array.isArray(data)) {
      setListings([]);
      setError('Could not load your agency listings. Make sure you are signed in with an approved agency account and have permission to view properties.');
      return;
    }
    setListings(data as Listing[]);
  };

  useEffect(() => { void load(); }, []);

  const stats = useMemo(() => {
    const approved = listings.filter((l) => l.approval_status === 'approved').length;
    const publicVisible = listings.filter((l) => l.approval_status === 'approved' && l.visibility === 'public').length;
    const hidden = listings.filter((l) => l.approval_status === 'approved' && l.visibility !== 'public').length;
    const pending = listings.filter((l) => l.approval_status === 'pending').length;
    return { total: listings.length, approved, publicVisible, hidden, pending };
  }, [listings]);

  const canPublish = (l: Listing) => l.approval_status === 'approved' && (!l.expires_at || new Date(l.expires_at).getTime() > Date.now());

  const toggleVisibility = async (listing: Listing) => {
    const next = listing.visibility === 'public' ? 'private' : 'public';
    if (next === 'public' && !canPublish(listing)) {
      showToast('error', 'Only approved, unexpired listings can be made public.');
      return;
    }

    const actionText = next === 'public' ? 'make this listing visible on the public marketplace' : 'hide this listing from the public marketplace';
    const confirmed = await confirmAction(`Do you want to ${actionText}?`, {
      title: next === 'public' ? 'Publish listing' : 'Hide listing',
      confirmLabel: next === 'public' ? 'Publish' : 'Hide',
    });
    if (!confirmed) return;

    setBusyId(listing.id);
    const res = await api.setPropertyMarketplaceVisibility(listing.id, next);
    setBusyId(null);
    if (!res.ok) {
      showToast('error', res.body?.message || 'Could not update listing visibility.');
      return;
    }
    const updated = res.body?.property || {};
    setListings((prev) => prev.map((item) => item.id === listing.id ? { ...item, ...updated, visibility: next } : item));
    showToast('success', res.body?.message || (next === 'public' ? 'Listing is now public.' : 'Listing is now hidden.'));
  };

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    const pricePKR = Number(form.pricePKR);
    const sizeSqYards = Number(form.sizeSqYards);
    if (!form.title.trim() || !form.sector.trim()) {
      showToast('error', 'Title and sector are required.');
      return;
    }
    if (!form.phase) {
      showToast('error', 'Phase is required.');
      return;
    }
    if (!Number.isFinite(pricePKR) || pricePKR < 0 || !Number.isFinite(sizeSqYards) || sizeSqYards < 0) {
      showToast('error', 'Price and size must be non-negative numbers.');
      return;
    }

    const location = form.location.trim() || [form.sector.trim(), 'Taiser Town Scheme 45', 'Karachi'].filter(Boolean).join(', ');
    const basePayload = {
      title: form.title.trim(),
      description: form.description.trim(),
      pricePKR,
      formattedPrice: `PKR ${pricePKR.toLocaleString()}`,
      phase: form.phase,
      sector: form.sector.trim(),
      block: form.block.trim() || undefined,
      streetNumber: form.streetNumber.trim() || undefined,
      plotNumber: form.plotNumber.trim() || undefined,
      fileNumber: form.fileNumber.trim() || undefined,
      sizeSqYards,
      type: form.type as PropertyType,
      status: form.status as PropertyStatus,
      location,
      contactPerson: form.contactPerson.trim(),
      contactPhone: form.contactPhone.trim(),
      contactWhatsApp: form.contactWhatsApp.trim() || form.contactPhone.trim(),
      possessionReady: form.status === 'Available',
    };
    const payload = editingId
      ? basePayload
      : { ...basePayload, images: [], features: [], isFeatured: false, mdaApproved: false, listing_purpose: 'sale', submit: false };

    setSaving(true);
    if (editingId) {
      const result = await updateProperty(editingId, payload as Partial<Property>);
      setSaving(false);
      if (!result.success) {
        showToast('error', result.error || 'Could not update listing.');
        return;
      }
      showToast('success', 'Listing updated. Approved public listings may require re-approval for public-facing edits.');
    } else {
      const result = await addProperty(payload as unknown as Omit<Property, 'id' | 'createdDate'>);
      setSaving(false);
      if (!result.success) {
        showToast('error', result.error || 'Could not create listing.');
        return;
      }
      showToast('success', 'Listing created as a private draft. Submit it for approval to make it public.');
    }
    setForm({ ...emptyForm });
    setEditingId(null);
    setShowForm(false);
    await load();
  };

  const handleEdit = (listing: Listing) => {
    setEditingId(listing.id);
    setForm({
      ...emptyForm,
      title: listing.title || '',
      description: listing.description || '',
      pricePKR: listing.pricePKR !== undefined ? String(listing.pricePKR) : '',
      phase: listing.phase || 'Phase 1',
      sector: listing.sector || '',
      block: listing.block || '',
      streetNumber: listing.streetNumber || '',
      plotNumber: listing.plotNumber || '',
      fileNumber: listing.fileNumber || '',
      sizeSqYards: listing.sizeSqYards !== undefined ? String(listing.sizeSqYards) : '',
      type: listing.type || 'Residential Plot',
      status: listing.status || 'Available',
      location: listing.location || '',
      contactPerson: listing.contactPerson || '',
      contactPhone: listing.contactPhone || '',
      contactWhatsApp: listing.contactWhatsApp || listing.contactPhone || '',
    });
    setShowForm(true);
  };

  const handleSubmitForApproval = async (listing: Listing) => {
    setBusyId(listing.id);
    const res = await api.submitPropertyForApproval(listing.id);
    setBusyId(null);
    if (!res.ok) {
      showToast('error', res.body?.message || 'Could not submit listing for approval.');
      return;
    }
    showToast('success', res.body?.message || 'Listing submitted for approval.');
    await load();
  };

  const handleDelete = async (listing: Listing) => {
    const confirmed = await confirmAction(`Move listing "${listing.title || 'Untitled'}" to trash? This hides it but keeps an audit trail.`, {
      title: 'Delete listing',
      confirmLabel: 'Move to trash',
    });
    if (!confirmed) return;
    setBusyId(listing.id);
    const result = await deleteProperty(listing.id);
    setBusyId(null);
    if (!result.success) {
      showToast('error', result.error || 'Could not delete listing.');
      return;
    }
    await load();
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div className="space-y-1">
          <h2 className="font-serif-luxury text-2xl font-bold text-white">Public Listings & Marketplace Visibility</h2>
          <p className="text-sm text-slate-400">Control which of your approved listings appear on the public website and your agency profile. Approval and moderation rules are enforced by the backend.</p>
        </div>
        <div className="flex items-center gap-2">
          <button onClick={() => { window.history.pushState({}, '', withBase('/agencies')); window.dispatchEvent(new PopStateEvent('popstate')); }} className="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-slate-700 bg-[#0B1220] text-slate-200 hover:text-white text-sm">
            <ExternalLink className="w-4 h-4" /> View agencies
          </button>
          <button onClick={() => void load()} className="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-[#E7C878] hover:bg-[#F3C464] text-[#0B1220] font-semibold text-sm">
            <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin' : ''}`} /> Refresh
          </button>
          <button onClick={() => { if (showForm) { setShowForm(false); setEditingId(null); setForm({ ...emptyForm }); } else { setShowForm(true); } }} className="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-emerald-500/90 hover:bg-emerald-400 text-[#0B1220] font-semibold text-sm">
            <Plus className="w-4 h-4" /> {showForm ? 'Cancel' : 'Add listing'}
          </button>
        </div>
      </div>

      {showForm && (
        <form onSubmit={handleCreate} className="rounded-2xl border border-emerald-500/30 bg-[#0B1220] p-4 sm:p-5 space-y-4">
          <h3 className="font-semibold text-white">{editingId ? 'Edit listing (PATCH /properties)' : 'New listing (saved to the agency\'s MariaDB records)'}</h3>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-sm">
            <label className="block"><span className="text-slate-400">Title *</span><input value={form.title} onChange={(e) => setField('title', e.target.value)} required className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Price PKR *</span><input type="number" min="0" value={form.pricePKR} onChange={(e) => setField('pricePKR', e.target.value)} required className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Phase *</span><select value={form.phase} onChange={(e) => setField('phase', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white">{PHASES.map((p) => <option key={p} value={p}>{p}</option>)}</select></label>
            <label className="block"><span className="text-slate-400">Sector *</span><input value={form.sector} onChange={(e) => setField('sector', e.target.value)} required className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Size (Sq. Yds) *</span><input type="number" min="0" value={form.sizeSqYards} onChange={(e) => setField('sizeSqYards', e.target.value)} required className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Block</span><input value={form.block} onChange={(e) => setField('block', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Plot number</span><input value={form.plotNumber} onChange={(e) => setField('plotNumber', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">File number</span><input value={form.fileNumber} onChange={(e) => setField('fileNumber', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Street number</span><input value={form.streetNumber} onChange={(e) => setField('streetNumber', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Type</span><select value={form.type} onChange={(e) => setField('type', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white">{TYPES.map((t) => <option key={t} value={t}>{t}</option>)}</select></label>
            <label className="block"><span className="text-slate-400">Status</span><select value={form.status} onChange={(e) => setField('status', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white">{STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}</select></label>
            <label className="block"><span className="text-slate-400">Location</span><input value={form.location} onChange={(e) => setField('location', e.target.value)} placeholder="defaults to sector + Scheme 45" className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Contact person</span><input value={form.contactPerson} onChange={(e) => setField('contactPerson', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
            <label className="block"><span className="text-slate-400">Contact phone</span><input value={form.contactPhone} onChange={(e) => setField('contactPhone', e.target.value)} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
          </div>
          <label className="block text-sm"><span className="text-slate-400">Description</span><textarea value={form.description} onChange={(e) => setField('description', e.target.value)} rows={3} className="mt-1 w-full rounded-lg border border-slate-700 bg-[#07141E] px-3 py-2 text-white" /></label>
          <div className="flex items-center gap-2">
            <button type="submit" disabled={saving} className="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-[#0B1220] font-semibold text-sm disabled:opacity-50">{saving ? 'Saving…' : editingId ? 'Save changes' : 'Create draft listing'}</button>
            <span className="text-xs text-slate-500">Created as a private draft; submit for approval before publishing.</span>
          </div>
        </form>
      )}

      <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
        {[
          { label: 'Total listings', value: stats.total },
          { label: 'Approved', value: stats.approved },
          { label: 'Public now', value: stats.publicVisible },
          { label: 'Hidden', value: stats.hidden },
          { label: 'Pending approval', value: stats.pending },
        ].map((item) => (
          <div key={item.label} className="rounded-xl border border-slate-800 bg-[#0B1220] p-4">
            <div className="text-xl font-bold text-white">{item.value}</div>
            <div className="text-[11px] uppercase tracking-wide text-slate-400 mt-1">{item.label}</div>
          </div>
        ))}
      </div>

      {error && (
        <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200 flex gap-2">
          <AlertCircle className="w-4 h-4 mt-0.5 shrink-0" /> <span>{error}</span>
        </div>
      )}

      <div className="rounded-2xl border border-slate-800 bg-[#0B1220] overflow-hidden">
        <div className="px-4 sm:px-5 py-4 border-b border-slate-800 flex items-center justify-between gap-3">
          <div className="flex items-center gap-2 text-slate-300 text-sm">
            <ShieldCheck className="w-4 h-4 text-[#E7C878]" /> Visibility changes apply immediately to public API/pages for eligible listings.
          </div>
        </div>

        {loading ? (
          <div className="p-10 text-center text-slate-400">Loading agency listings...</div>
        ) : listings.length === 0 ? (
          <div className="p-10 text-center space-y-2">
            <Home className="w-10 h-10 text-slate-600 mx-auto" />
            <h3 className="text-white font-semibold">No agency listings found</h3>
            <p className="text-slate-400 text-sm">Create or assign listings to this agency. Once approved, you can control their public visibility here.</p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-[#07141E] text-slate-400 text-xs uppercase tracking-wide">
                <tr>
                  <th className="px-4 py-3">Listing</th>
                  <th className="px-4 py-3">Type / Purpose</th>
                  <th className="px-4 py-3">Price</th>
                  <th className="px-4 py-3">Approval</th>
                  <th className="px-4 py-3">Marketplace</th>
                  <th className="px-4 py-3">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-800">
                {listings.map((listing) => {
                  const isPublic = listing.visibility === 'public' && listing.approval_status === 'approved';
                  const eligible = canPublish(listing);
                  const busy = busyId === listing.id;
                  return (
                    <tr key={listing.id} className="hover:bg-white/[0.02]">
                      <td className="px-4 py-4">
                        <div className="flex items-center gap-3 min-w-[240px]">
                          <div className="w-14 h-14 rounded-lg overflow-hidden bg-[#07141E] border border-slate-800 shrink-0 flex items-center justify-center">
                            {listing.images?.[0] ? <img src={listing.images[0]} alt="" className="w-full h-full object-cover" /> : <Home className="w-5 h-5 text-slate-600" />}
                          </div>
                          <div className="min-w-0">
                            <div className="font-semibold text-white truncate max-w-[280px]">{listing.title || 'Untitled listing'}</div>
                            <div className="text-xs text-slate-400 truncate max-w-[280px]">{[listing.location, listing.sector, listing.block].filter(Boolean).join(' · ') || 'Location not set'}</div>
                            {listing.isFeatured ? <span className="inline-flex mt-1 px-2 py-0.5 rounded text-[10px] font-bold bg-[#E7C878]/15 text-[#E7C878] border border-[#E7C878]/30">Featured</span> : null}
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-4 text-slate-300">
                        <div>{listing.type || '—'}</div>
                        <div className="text-xs text-slate-500 capitalize">{listing.listing_purpose || 'sale'}</div>
                      </td>
                      <td className="px-4 py-4 text-[#F6E3B4] font-semibold whitespace-nowrap">{formatPrice(listing.pricePKR, listing.formattedPrice)}</td>
                      <td className="px-4 py-4">
                        <span className={`inline-flex px-2.5 py-1 rounded-full text-xs font-bold border ${
                          listing.approval_status === 'approved' ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' :
                          listing.approval_status === 'pending' ? 'bg-amber-500/15 text-amber-300 border-amber-500/30' :
                          listing.approval_status === 'rejected' ? 'bg-rose-500/15 text-rose-300 border-rose-500/30' :
                          'bg-slate-700/40 text-slate-300 border-slate-600'
                        }`}>
                          {listing.approval_status || 'draft'}
                        </span>
                      </td>
                      <td className="px-4 py-4">
                        <div className="flex flex-col gap-1.5">
                          <span className={`inline-flex w-fit px-2.5 py-1 rounded-full text-xs font-bold border ${isPublic ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' : 'bg-slate-700/40 text-slate-300 border-slate-600'}`}>
                            {isPublic ? 'Public' : 'Hidden'}
                          </span>
                          {!eligible && listing.approval_status === 'approved' && <span className="text-[11px] text-amber-300">Expired/unavailable</span>}
                          {listing.approval_status !== 'approved' && <span className="text-[11px] text-slate-400">Must be approved to publish</span>}
                        </div>
                      </td>
                      <td className="px-4 py-4">
                        <div className="flex flex-wrap items-center gap-2">
                          <button
                            onClick={() => void toggleVisibility(listing)}
                            disabled={busy || (!eligible && !isPublic)}
                            className={`inline-flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-bold transition disabled:opacity-40 disabled:cursor-not-allowed ${
                              isPublic ? 'bg-slate-800 hover:bg-slate-700 text-white' : 'bg-[#E7C878] hover:bg-[#F3C464] text-[#0B1220]'
                            }`}
                          >
                            {busy ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : isPublic ? <EyeOff className="w-3.5 h-3.5" /> : <Eye className="w-3.5 h-3.5" />}
                            {isPublic ? 'Hide' : 'Publish'}
                          </button>
                          {(listing.approval_status === 'draft' || listing.approval_status === 'rejected') && (
                            <button
                              onClick={() => void handleSubmitForApproval(listing)}
                              disabled={busy}
                              title="Submit for moderation"
                              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30 hover:bg-amber-500/25 disabled:opacity-40 disabled:cursor-not-allowed"
                            >
                              <ShieldCheck className="w-3.5 h-3.5" /> Submit
                            </button>
                          )}
                          <button
                            onClick={() => handleEdit(listing)}
                            disabled={busy}
                            title="Edit listing"
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-sky-500/15 text-sky-300 border border-sky-500/30 hover:bg-sky-500/25 disabled:opacity-40 disabled:cursor-not-allowed"
                          >
                            <Pencil className="w-3.5 h-3.5" /> Edit
                          </button>
                          <button
                            onClick={() => void handleDelete(listing)}
                            disabled={busy}
                            title="Move to trash"
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30 hover:bg-rose-500/25 disabled:opacity-40 disabled:cursor-not-allowed"
                          >
                            <Trash2 className="w-3.5 h-3.5" /> Delete
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
};
