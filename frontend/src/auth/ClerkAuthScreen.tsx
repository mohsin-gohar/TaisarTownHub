import React, { useState } from 'react';
import { SignIn, SignUp, useClerk } from '@clerk/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import { AuthPage } from '../components/public/AuthPage';
import { useApp } from '../context/AppContext';
import { mfaPayloadCode } from '../domain/mfa';

interface ClerkAuthScreenProps {
  initialTab?: 'signin' | 'register';
}

const ClerkMfaChallenge: React.FC = () => {
  const { pendingClerkMfa, verifyClerkMfa, cancelClerkMfa, showToast } = useApp();
  const { signOut } = useClerk();
  const [code, setCode] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  if (!pendingClerkMfa) return null;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    const value = code.trim();
    if (!value) {
      setError('Enter the verification code from your authenticator app.');
      return;
    }
    setBusy(true);
    setError('');
    const result = await verifyClerkMfa(mfaPayloadCode(value));
    setBusy(false);
    if (!result.success) {
      setError(result.error || 'That verification code is not valid.');
      return;
    }
    setCode('');
  };

  const handleSignOut = async () => {
    cancelClerkMfa();
    try {
      await signOut();
    } catch {
      showToast('error', 'Signed out locally. Clerk session could not be closed cleanly.');
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4 animate-fadeIn">
      <div className="flex items-start gap-2.5">
        <span className="mt-0.5 inline-flex w-8 h-8 items-center justify-center rounded-lg bg-[#E7C878]/10 border border-[#E7C878]/30 shrink-0">
          <ShieldCheck className="w-4 h-4 text-[#E7C878]" />
        </span>
        <div>
          <p className="text-xs font-semibold text-white">Two-factor verification</p>
          <p className="text-[11px] text-slate-400 mt-0.5 leading-relaxed">
            Your Laravel account requires app MFA. Enter the 6-digit authenticator code or a recovery code to continue.
          </p>
        </div>
      </div>
      <div className="space-y-1.5">
        <label className="text-[11px] font-semibold text-slate-300 flex items-center gap-1.5">
          <KeyRound className="w-3.5 h-3.5 text-[#E7C878]" />
          <span>Authenticator code or recovery code</span>
        </label>
        <input
          type="text"
          inputMode="numeric"
          autoComplete="one-time-code"
          required
          value={code}
          onChange={(e) => setCode(e.target.value)}
          placeholder="123456"
          aria-label="Two-factor verification code"
          className="w-full bg-[#07141E] text-white text-sm rounded-xl px-3.5 py-2.5 border border-slate-700 focus:border-[#E7C878] focus:outline-none font-mono tracking-widest"
        />
      </div>
      {error && (
        <p role="alert" className="rounded-xl border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-[11px] text-rose-200">
          {error}
        </p>
      )}
      <div className="flex items-center gap-2">
        <button
          type="submit"
          disabled={busy}
          className="flex-1 py-2.5 px-4 rounded-xl bg-[#E7C878] hover:bg-[#F3C464] text-[#0B1220] font-bold text-xs transition-all cursor-pointer shadow-lg shadow-[#E7C878]/20 disabled:opacity-60"
        >
          <span>{busy ? 'Verifying…' : 'Verify & Continue'}</span>
        </button>
        <button
          type="button"
          onClick={() => void handleSignOut()}
          className="px-3 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold transition cursor-pointer"
        >
          Sign out
        </button>
      </div>
    </form>
  );
};

export const ClerkAuthScreen: React.FC<ClerkAuthScreenProps> = ({ initialTab = 'signin' }) => {
  const [legacy, setLegacy] = useState(false);
  const { pendingClerkMfa } = useApp();

  if (legacy) {
    return <AuthPage initialTab={initialTab} />;
  }

  return (
    <div className="min-h-screen bg-[#070B14] text-slate-100 flex items-center justify-center px-4 py-16">
      <div className="w-full max-w-md">
        <div className="text-center mb-6">
          <p className="text-[#E7C878] font-black tracking-[0.3em] text-xs uppercase">TaisarTownHub</p>
          <p className="mt-2 text-sm text-slate-400">
            {pendingClerkMfa ? 'Complete account verification' : 'Clerk authentication (feature-flagged Stage 2 foundation)'}
          </p>
        </div>
        <div className="rounded-2xl border border-white/10 bg-[#07141E] p-4">
          {pendingClerkMfa ? (
            <ClerkMfaChallenge />
          ) : initialTab === 'register' ? (
            <SignUp routing="hash" signInUrl="/login" fallbackRedirectUrl="/admin" />
          ) : (
            <SignIn routing="hash" signUpUrl="/register" fallbackRedirectUrl="/admin" />
          )}
        </div>
        {!pendingClerkMfa && (
          <button
            type="button"
            onClick={() => setLegacy(true)}
            className="mt-4 w-full text-center text-sm text-slate-300 underline underline-offset-4 hover:text-[#E7C878]"
          >
            Use existing Sanctum sign-in (fallback)
          </button>
        )}
      </div>
    </div>
  );
};
