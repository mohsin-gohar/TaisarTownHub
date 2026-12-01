import React, { useEffect, useState } from 'react';
import { useApp } from '../../context/AppContext';
import { getPendingMfaChallenge, clearPendingMfaChallenge } from '../../services/api';
import { MfaChallengeForm } from '../common/MfaChallengeForm';
import { useSectorOptions } from '../../hooks/useSectorOptions';
import { PHASE_OPTIONS, sectorsForPhase } from '../../utils/sectorOptions';
import {
  ArrowRight,
  X,
  Shield,
  Briefcase,
  Mail,
  Lock,
  Phone,
  MapPin,
  Eye,
  EyeOff
} from 'lucide-react';

interface AdminLoginModalProps {
  initialTab?: 'signin' | 'register';
}

export const AdminLoginModal: React.FC<AdminLoginModalProps> = ({ initialTab = 'signin' }) => {
  const {
    loginWithCredentials,
    registerDealerAccount,
    setCurrentView,
    currentTheme,
    showToast,
  } = useApp();
  const { sectors: sectorOptions, loading: sectorsLoading, error: sectorsError } = useSectorOptions();

  const [tab, setTab] = useState<'signin' | 'register'>(initialTab);
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [emailInput, setEmailInput] = useState('');
  const [busy, setBusy] = useState(false);
  // Phase 6: second-factor challenge returned by the sign-in request.
  const [mfaChallenge, setMfaChallenge] = useState<{ challenge: string; expiresIn: number } | null>(null);

  // Registration state
  const [regFullName, setRegFullName] = useState('');
  const [regEmail, setRegEmail] = useState('');
  const [regPhone, setRegPhone] = useState('');
  const [regAgency, setRegAgency] = useState('');
  const [regPhase, setRegPhase] = useState('');
  const [regSector, setRegSector] = useState('');
  const visibleRegSectors = sectorsForPhase(sectorOptions, regPhase);

  useEffect(() => {
    if (sectorsLoading) return;
    if (regSector === '') return;
    if (visibleRegSectors.some((sector) => sector.name === regSector)) return;
    setRegSector('');
  }, [visibleRegSectors, regSector, sectorsLoading]);
  const [regPassword, setRegPassword] = useState('');
  const [regConfirmPassword, setRegConfirmPassword] = useState('');

  const handleLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    const email = emailInput.trim();
    if (!email) {
      showToast('error', 'Please enter your account email.');
      return;
    }
    if (!password) {
      showToast('error', 'Please enter your account password.');
      return;
    }
    setBusy(true);
    try {
      const result = await loginWithCredentials(email, password);
      if (result.success) {
        setCurrentView('admin');
        return;
      }

      // The API may have answered with a second-factor challenge instead of a
      // token — in that case the account is not locked, it just needs a code.
      const pending = getPendingMfaChallenge();
      if (pending?.challenge) {
        setMfaChallenge(pending);
        return;
      }
    } finally {
      setBusy(false);
    }
  };

  const handleMfaVerified = () => {
    clearPendingMfaChallenge();
    setMfaChallenge(null);
    // The token is stored by the API layer; a reload lets the app bootstrap
    // the authenticated workspace from the stored session.
    window.location.assign('/admin');
  };

  const handleRegister = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;

    if (regPassword && regConfirmPassword && regPassword !== regConfirmPassword) {
      showToast('error', 'Passwords do not match.');
      return;
    }

    setBusy(true);
    try {
      const result = await registerDealerAccount({
        fullName: regFullName,
        email: regEmail,
        password: regPassword,
        phone: regPhone,
        agencyOrBranch: regAgency,
        sectorFocus: regSector || undefined,
        phase: regPhase || undefined,
      });

      if (result.success) {
        setCurrentView('admin');
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md animate-fadeIn overflow-y-auto">
      <div className="relative w-full max-w-lg bg-[#0B1220] border border-[#E7C878]/40 rounded-2xl p-6 sm:p-8 shadow-2xl space-y-4 my-auto">
        <button
          onClick={() => setCurrentView('home')}
          className="absolute top-4 right-4 text-slate-400 hover:text-white p-1 rounded-lg cursor-pointer"
          title="Close Modal"
        >
          <X className="w-5 h-5" />
        </button>

        <div className="text-center space-y-1.5">
          <div className="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#E7C878] to-[#8C6D37] flex items-center justify-center mx-auto shadow-lg shadow-[#E7C878]/20 border border-[#F6E3B4]/40">
            <Shield className="w-6 h-6 text-[#0B1220]" />
          </div>
          <h2 className="font-serif-luxury text-xl font-bold text-white">
            Agency Management & ERP Portal
          </h2>
          <p className="text-xs text-slate-400">
            {currentTheme.agencyName} Back-Office Operations, Financial Ledger & Scheme 45 Registry
          </p>
        </div>

        {/* Tab Switcher: Sign In vs Register */}
        <div className="grid grid-cols-2 p-1 rounded-xl bg-[#07141E] border border-slate-800 text-xs">
          <button
            type="button"
            onClick={() => setTab('signin')}
            className={`py-2 rounded-lg font-bold transition-all cursor-pointer ${
              tab === 'signin'
                ? 'bg-[#E7C878] text-[#0B1220] shadow'
                : 'text-slate-400 hover:text-white'
            }`}
          >
            Portal Sign In
          </button>
          <button
            type="button"
            onClick={() => setTab('register')}
            className={`py-2 rounded-lg font-bold transition-all cursor-pointer ${
              tab === 'register'
                ? 'bg-[#E7C878] text-[#0B1220] shadow'
                : 'text-slate-400 hover:text-white'
            }`}
          >
            Register as Dealer
          </button>
        </div>

        {/* TAB 1: SIGN IN */}
        {tab === 'signin' && mfaChallenge && (
          <MfaChallengeForm
            challenge={mfaChallenge.challenge}
            expiresIn={mfaChallenge.expiresIn}
            onVerified={handleMfaVerified}
            onCancel={() => {
              clearPendingMfaChallenge();
              setMfaChallenge(null);
            }}
            compact
          />
        )}

        {tab === 'signin' && !mfaChallenge && (
          <form onSubmit={handleLogin} className="space-y-4 animate-fadeIn">
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-slate-300 flex items-center gap-1.5">
                <Mail className="w-3.5 h-3.5 text-[#E7C878]" />
                <span>Account Email</span>
              </label>
              <input
                type="email"
                required
                value={emailInput}
                onChange={(e) => setEmailInput(e.target.value)}
                placeholder="admin@taisartownhub.com (or dealer email)"
                className="w-full bg-[#07141E] text-white text-xs rounded-xl px-3.5 py-2.5 border border-slate-700 focus:border-[#E7C878] focus:outline-none"
              />
            </div>

            <div className="space-y-1.5">
              <div className="flex items-center justify-between">
                <label className="text-xs font-semibold text-slate-300 flex items-center gap-1.5">
                  <Lock className="w-3.5 h-3.5 text-[#E7C878]" />
                  <span>Password</span>
                </label>
                <button
                  type="button"
                  onClick={() => setShowPassword(!showPassword)}
                  className="text-[11px] text-slate-400 hover:text-[#E7C878] flex items-center gap-1 cursor-pointer"
                >
                  {showPassword ? <EyeOff className="w-3.5 h-3.5" /> : <Eye className="w-3.5 h-3.5" />}
                  <span>{showPassword ? 'Hide' : 'Show'}</span>
                </button>
              </div>
              <input
                type={showPassword ? 'text' : 'password'}
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder="Enter password"
                className="w-full bg-[#07141E] text-white text-xs rounded-xl px-3.5 py-2.5 border border-slate-700 focus:border-[#E7C878] focus:outline-none font-mono"
              />
            </div>

            <button
              type="submit"
              disabled={busy}
              className="w-full py-3 px-4 rounded-xl bg-[#E7C878] hover:bg-[#F3C464] text-[#0B1220] font-bold text-xs transition-all flex items-center justify-center gap-2 cursor-pointer shadow-lg shadow-[#E7C878]/20 disabled:opacity-60"
            >
              <span>{busy ? 'Authenticating…' : 'Sign In to Dashboard'}</span>
              <ArrowRight className="w-4 h-4" />
            </button>
          </form>
        )}

        {/* TAB 2: REGISTER */}
        {tab === 'register' && (
          <form onSubmit={handleRegister} className="space-y-3 pt-1 animate-fadeIn">
            <div className="bg-[#07141E] border border-slate-800 rounded-xl p-3 text-xs text-slate-300">
              <span className="font-bold text-[#E7C878] block mb-0.5">
                Join Taiser Town Scheme 45 Dealer Network
              </span>
              <p className="text-[10px] text-slate-400">
                Register as an associate consultant to track inventory files, submit buyers, and view commissions.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">Full Name *</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Asad Siddiqui"
                  value={regFullName}
                  onChange={(e) => setRegFullName(e.target.value)}
                  className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none"
                />
              </div>

              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">WhatsApp / Phone *</label>
                <input
                  type="tel"
                  required
                  placeholder="0300-1234567"
                  value={regPhone}
                  onChange={(e) => setRegPhone(e.target.value)}
                  className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none font-mono"
                />
              </div>
            </div>

            <div>
              <label className="text-[10px] font-semibold text-slate-300 block mb-1">Email *</label>
              <input
                type="email"
                required
                placeholder="consultant@agency.pk"
                value={regEmail}
                onChange={(e) => setRegEmail(e.target.value)}
                className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">Agency / Brokerage *</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Al-Madina Realty"
                  value={regAgency}
                  onChange={(e) => setRegAgency(e.target.value)}
                  className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none"
                />
              </div>

              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">Phase</label>
                <select
                  value={regPhase}
                  onChange={(e) => { setRegPhase(e.target.value); setRegSector(''); }}
                  className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none cursor-pointer"
                >
                  <option value="">Select phase</option>
                  {PHASE_OPTIONS.map((phase) => (
                    <option key={phase.value} value={phase.value}>{phase.label}</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">Sector Focus</label>
                <select
                  value={regSector}
                  onChange={(e) => setRegSector(e.target.value)}
                  disabled={!regPhase}
                  className={`w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none ${regPhase ? 'cursor-pointer' : 'opacity-60 cursor-not-allowed'}`}
                >
                  <option value="">
                    {!regPhase
                      ? 'Select a phase first'
                      : sectorsLoading
                        ? 'Loading sectors…'
                        : sectorsError
                          ? sectorsError
                          : visibleRegSectors.length === 0
                            ? 'No sectors available for this phase'
                            : 'Any sector'}
                  </option>
                  {visibleRegSectors.map((sector) => (
                    <option key={sector.name} value={sector.name}>
                      {sector.name}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">Password</label>
                <input
                  type="password"
                  placeholder="Min 8 characters"
                  value={regPassword}
                  onChange={(e) => setRegPassword(e.target.value)}
                  className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none font-mono"
                />
              </div>

              <div>
                <label className="text-[10px] font-semibold text-slate-300 block mb-1">Confirm Password</label>
                <input
                  type="password"
                  placeholder="Repeat password"
                  value={regConfirmPassword}
                  onChange={(e) => setRegConfirmPassword(e.target.value)}
                  className="w-full bg-[#07141E] text-white text-xs rounded-lg px-3 py-2 border border-slate-700 focus:border-[#E7C878] focus:outline-none font-mono"
                />
              </div>
            </div>

            <button
              type="submit"
              disabled={busy}
              className="w-full py-2.5 px-4 rounded-xl bg-[#E7C878] hover:bg-[#F3C464] text-[#0B1220] font-bold text-xs transition-colors flex items-center justify-center gap-2 cursor-pointer shadow-lg shadow-[#E7C878]/20 disabled:opacity-60"
            >
              <span>{busy ? 'Registering…' : 'Register & Enter Dashboard'}</span>
              <ArrowRight className="w-4 h-4" />
            </button>
          </form>
        )}

        <div className="text-center pt-1">
          <button
            onClick={() => setCurrentView('home')}
            className="text-xs text-slate-400 hover:text-white cursor-pointer"
          >
            Return to Public Website
          </button>
        </div>
      </div>
    </div>
  );
};
