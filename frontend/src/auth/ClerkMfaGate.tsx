import React, { useState } from 'react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import { useApp } from '../context/AppContext';
import { CLERK_INTEGRATION_ACTIVE } from '../config/clerk';

/**
 * Second-factor gate for Clerk sessions.
 *
 * Clerk proves the user's identity, but accounts with an enrolled TOTP factor
 * must still complete the app's own MFA step. Protected API routes answer
 * `403 { mfa_required: true }` until `POST /auth/mfa/verify-clerk-session`
 * stamps the Clerk session id (sid). This overlay blocks the workspace while
 * that step is pending; it never issues or stores a Sanctum token.
 */
export const ClerkMfaGate: React.FC = () => {
  const { clerkMfaRequired, submitClerkMfa, logoutAdmin } = useApp();
  const [code, setCode] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  if (!CLERK_INTEGRATION_ACTIVE || !clerkMfaRequired) return null;

  const handleSubmit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (busy) return;

    const value = code.trim();
    if (!value) {
      setError('Enter the verification code from your authenticator app.');
      return;
    }

    setBusy(true);
    setError('');
    const result = await submitClerkMfa(value);
    setBusy(false);
    if (!result.success) {
      setError(result.error || 'That verification code is not valid.');
    }
  };

  return (
    <div
      className="fixed inset-0 z-[100] flex items-center justify-center bg-[#070B14]/95 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="clerk-mfa-title"
    >
      <div className="w-full max-w-sm rounded-2xl border border-slate-700 bg-[#0B1220] p-5 shadow-2xl">
        <div className="flex items-start gap-2.5">
          <span className="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[#E7C878]/30 bg-[#E7C878]/10">
            <ShieldCheck className="h-4 w-4 text-[#E7C878]" />
          </span>
          <div>
            <h2 id="clerk-mfa-title" className="text-sm font-semibold text-white">
              Two-factor verification
            </h2>
            <p className="mt-0.5 text-[11px] leading-relaxed text-slate-400">
              Your sign-in is verified. Enter the code from your authenticator app (or a recovery
              code) to unlock the workspace.
            </p>
          </div>
        </div>

        <form onSubmit={handleSubmit} className="mt-4 space-y-3">
          <div className="space-y-1.5">
            <label className="flex items-center gap-1.5 text-[11px] font-semibold text-slate-300">
              <KeyRound className="h-3.5 w-3.5 text-[#E7C878]" />
              <span>Authenticator code or recovery code</span>
            </label>
            <input
              type="text"
              inputMode="numeric"
              autoComplete="one-time-code"
              required
              value={code}
              onChange={(event) => setCode(event.target.value)}
              placeholder="123456"
              aria-label="Two-factor verification code"
              className="w-full rounded-xl border border-slate-700 bg-[#07141E] px-3.5 py-2.5 font-mono text-sm tracking-widest text-white focus:border-[#E7C878] focus:outline-none"
            />
          </div>

          {error && (
            <p
              role="alert"
              className="rounded-xl border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-[11px] text-rose-200"
            >
              {error}
            </p>
          )}

          <div className="flex items-center gap-2">
            <button
              type="submit"
              disabled={busy}
              className="flex-1 rounded-xl bg-[#E7C878] px-4 py-2.5 text-xs font-bold text-[#0B1220] shadow-lg shadow-[#E7C878]/20 transition-all hover:bg-[#F3C464] disabled:opacity-60"
            >
              {busy ? 'Verifying…' : 'Verify & Continue'}
            </button>
            <button
              type="button"
              onClick={() => logoutAdmin()}
              className="rounded-xl bg-slate-800 px-3 py-2.5 text-xs font-semibold text-slate-200 transition hover:bg-slate-700"
            >
              Sign out
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
