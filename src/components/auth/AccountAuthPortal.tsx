import React, { useMemo, useState } from 'react';
import { ArrowLeft, ArrowRight, BadgeCheck, Building2, Coins, Eye, EyeOff, Home, LockKeyhole, Mail, Phone, ShieldCheck, UserRound } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { postJson, setAuthToken } from '../../utils/apiStore';
import { loginBroker } from '../../utils/brokerStorage';
import { loginAffiliate } from '../../utils/affiliateStorage';
import { passwordProblem, PASSWORD_HINT } from '../../utils/password';

type Role = 'owner' | 'broker' | 'affiliate';
type Account = { id: string; name: string; email: string; phone: string; role: string; createdAt: string };

const ROLE_COPY: Record<Role, { label: string; icon: any; text: string }> = {
  owner: { label: 'Property Buyer / Owner', icon: Home, text: 'Property khareedne ya kiraye par lene wale yahin sign in karein. Enquiry aur booking bhejein, ya apni property free list karein, sab ek hi account mein.' },
  broker: { label: 'Broker / Realtor', icon: Building2, text: 'Verified broker workspace: apni listings, leads aur profile ek jagah.' },
  affiliate: { label: 'Affiliate Partner', icon: Coins, text: 'Property referrals bhejein aur apna commission track karein.' },
};

export const AccountAuthPortal: React.FC<{ mode: 'register' | 'signin' }> = ({ mode }) => {
  const { setActiveView, setActiveRole, setCurrentUser, showToast, continueAfterLogin } = useApp();
  const [role, setRole] = useState<Role>('owner');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');
  const [show, setShow] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const copy = useMemo(() => ROLE_COPY[role], [role]);
  const RoleIcon = copy.icon;

  // Brokers and affiliates have their own detailed (admin-verified) sign-up forms.
  const registerElsewhere = mode === 'register' && role !== 'owner';

  const signInAsUser = (a: Account, token?: string) => {
    setAuthToken('user', token);
    setCurrentUser({ id: a.id, name: a.name, email: a.email, phone: a.phone, role: 'customer', city: 'Chhatrapati Sambhajinagar', createdAt: a.createdAt, isVerified: true } as any);
    setActiveRole('public');
    showToast(`Welcome, ${a.name || 'there'}!`, 'success');
    continueAfterLogin('my-account');
  };

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    if (registerElsewhere) {
      setActiveView(role === 'broker' ? 'broker-register' : 'affiliate-register');
      return;
    }
    const login = email.trim().toLowerCase();
    if (!login || !password) return setError('Email/mobile aur password daalein.');
    setBusy(true);
    try {
      if (mode === 'register') {
        if (!name.trim() || !phone.trim()) return setError('Naam aur mobile number daalein.');
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(login)) return setError('Sahi email address daalein.');
        if (phone.replace(/\D/g, '').length < 10) return setError('10-digit mobile number daalein.');
        const weak = passwordProblem(password);
        if (weak) return setError(weak);
        const a = { id: `acct-${Date.now()}`, name: name.trim(), email: login, phone: phone.trim(), role: 'owner', createdAt: new Date().toISOString() };
        const r = await postJson<{ record?: Account; token?: string }>('/api/auth/user/register', { record: a, password });
        if (!r.ok) return setError(r.data?.error || 'Account nahi ban paya. Dobara try karein.');
        signInAsUser(r.data.record || a, r.data.token);
        return;
      }

      if (role === 'owner') {
        const r = await postJson<{ record?: Account; token?: string }>('/api/auth/user/login', { login, password });
        const a = r.data?.record;
        if (!r.ok || !a) return setError(r.status === 401 ? 'Email/mobile ya password galat hai.' : (r.data?.error || 'Sign in nahi hua. Dobara try karein.'));
        signInAsUser(a, r.data.token);
      } else if (role === 'broker') {
        const r = await loginBroker(login, password);
        if (!r.ok || !r.account) return setError(r.status === 401 ? 'Email/mobile ya password galat hai.' : (r.error || 'Sign in nahi hua.'));
        if (r.account.status === 'rejected') return setError(r.account.reviewerNotes || 'Aapki broker application approve nahi hui. Broker desk se sampark karein.');
        if (!r.approved) return setError('Aapki broker application abhi admin review mein hai. Approve hote hi aap login kar payenge.');
        setActiveRole('broker');
        setCurrentUser({ id: r.account.id, name: r.account.personal.fullName, email: r.account.personal.email, phone: r.account.personal.mobile, role: 'realtor', city: r.account.personal.city, createdAt: r.account.submittedAt, isVerified: true } as any);
        showToast(`Welcome back, ${r.account.personal.fullName}!`, 'success');
        continueAfterLogin('broker-dashboard');
      } else {
        const r = await loginAffiliate(login, password);
        if (!r.ok || !r.app) return setError(r.status === 401 ? 'Email/mobile ya password galat hai.' : (r.error || 'Sign in nahi hua.'));
        if (r.app.status === 'rejected' || r.app.status === 'suspended') return setError('Aapka affiliate account active nahi hai. Support se sampark karein.');
        if (!r.approved) return setError('Aapki affiliate application abhi admin review mein hai.');
        setCurrentUser({ id: r.app.id, name: r.app.fullName, email: r.app.email, phone: r.app.mobile, role: 'affiliate', city: r.app.city, createdAt: r.app.submittedAt, isVerified: true } as any);
        showToast(`Welcome back, ${r.app.fullName}!`, 'success');
        continueAfterLogin('affiliate-dashboard');
      }
    } finally {
      setBusy(false);
    }
  };

  const tab = (r: Role, Icon: any, label: string) => (
    <button type="button" onClick={() => { setRole(r); setError(''); }} className={`flex flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl px-2 py-3 text-xs font-black sm:gap-2 sm:text-sm ${role === r ? 'bg-white text-[#214E9B] shadow-sm' : 'text-slate-500'}`}>
      <Icon className="h-4 w-4" /> {label}
    </button>
  );

  return <div className="min-h-[70vh] bg-[#F7F9FC] px-5 py-10 sm:px-8 lg:py-16"><div className="mx-auto max-w-5xl"><button onClick={() => setActiveView('home')} className="mb-6 inline-flex items-center gap-2 text-sm font-bold text-slate-600"><ArrowLeft className="h-4 w-4" /> Back to Auricity</button><div className="grid overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-xl lg:grid-cols-[.82fr_1.18fr]"><div className="bg-[#081A38] p-7 text-white sm:p-10"><div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-white/10"><ShieldCheck className="h-6 w-6 text-[#D9B45B]" /></div><p className="mt-8 text-xs font-black uppercase tracking-[.2em] text-[#D9B45B]">Auricity Account</p><h1 className="mt-2 text-3xl font-black sm:text-4xl">{mode === 'register' ? 'Create your Auricity account' : 'Welcome back to Auricity'}</h1><p className="mt-4 text-sm leading-6 text-blue-100">{mode === 'register' ? 'Buyer/Owner, Broker ya Affiliate — har account alag, apni ID aur apna panel.' : 'Apne Buyer/Owner, Broker ya Affiliate account mein sign in karein.'}</p><div className="mt-8 space-y-3"><div className="rounded-2xl border border-white/10 bg-white/5 p-4"><div className="flex items-center gap-3"><LockKeyhole className="h-5 w-5 text-emerald-300" /><div><p className="text-sm font-black">Secure login</p><p className="mt-1 text-xs text-blue-100/70">Passwords server par encrypted save hote hain.</p></div></div></div><div className="rounded-2xl border border-white/10 bg-white/5 p-4"><div className="flex items-center gap-3"><BadgeCheck className="h-5 w-5 text-[#D9B45B]" /><div><p className="text-sm font-black">Aapka record, aapke account mein</p><p className="mt-1 text-xs text-blue-100/70">Listings, enquiries aur bookings hamesha saved rehte hain.</p></div></div></div></div></div><div className="p-6 sm:p-10"><div className="mb-6 flex gap-1.5 rounded-2xl bg-slate-100 p-1.5">{tab('owner', Home, 'Buyer/Owner')}{tab('broker', Building2, 'Broker')}{tab('affiliate', Coins, 'Affiliate')}</div><div className="mb-6 rounded-2xl border border-blue-100 bg-blue-50/70 p-4"><div className="flex items-center gap-3"><RoleIcon className="h-5 w-5 text-[#214E9B]" /><div><p className="text-sm font-black">{copy.label}</p><p className="mt-1 text-xs text-slate-600">{copy.text}</p></div></div></div>
    {registerElsewhere ? (
      <div className="space-y-4">
        <p className="text-sm text-slate-600">{role === 'broker' ? 'Broker account ke liye verification form bharein (RERA / KYC). Admin approve karte hi aap email ya mobile + password se login kar payenge.' : 'Affiliate account ke liye application form bharein. Admin approve karte hi aap email ya mobile + password se login kar payenge.'}</p>
        <button onClick={() => setActiveView(role === 'broker' ? 'broker-register' : 'affiliate-register')} className="w-full rounded-2xl bg-[#102B59] px-5 py-3.5 text-sm font-black text-white">{role === 'broker' ? 'Open Broker Registration' : 'Open Affiliate Application'} <ArrowRight className="ml-1 inline h-4 w-4" /></button>
      </div>
    ) : (
      <form onSubmit={submit} className="space-y-4">{mode === 'register' && <><Field label="Full Name" icon={UserRound} value={name} onChange={setName} placeholder="Your full name" required /><Field label="Mobile Number" icon={Phone} value={phone} onChange={setPhone} placeholder="10-digit mobile number" required /></>}<Field label={mode === 'register' ? 'Email Address' : 'Email or Mobile'} icon={Mail} type={mode === 'register' ? 'email' : 'text'} value={email} onChange={setEmail} placeholder={mode === 'register' ? 'name@example.com' : 'Email ya 10-digit mobile'} required /><label className="block"><span className="text-xs font-black uppercase tracking-wider text-slate-600">Password *</span><div className="relative mt-2"><LockKeyhole className="absolute left-4 top-3.5 h-4 w-4 text-slate-400" /><input required type={show ? 'text' : 'password'} value={password} onChange={e => setPassword(e.target.value)} className="w-full rounded-2xl border border-slate-200 py-3 pl-11 pr-11 text-sm outline-none focus:border-[#214E9B] focus:ring-4 focus:ring-blue-100" placeholder={mode === 'register' ? PASSWORD_HINT : 'Your password'} /><button type="button" onClick={() => setShow(v => !v)} className="absolute right-3 top-2.5 rounded-xl p-2 text-slate-400">{show ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}</button></div>{mode === 'register' && <span className="mt-1 block text-[11px] text-slate-400">{PASSWORD_HINT}</span>}</label>{error && <div className="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-bold text-red-700">{error}</div>}<button disabled={busy} className="w-full rounded-2xl bg-[#102B59] px-5 py-3.5 text-sm font-black text-white disabled:opacity-60">{busy ? 'Please wait…' : mode === 'register' ? 'Create Account' : 'Sign In'} <ArrowRight className="ml-1 inline h-4 w-4" /></button></form>
    )}
    <div className="mt-7 border-t border-slate-100 pt-5 text-center text-xs text-slate-500">{mode === 'register' ? <>Already registered? <button onClick={() => setActiveView('signin')} className="font-black text-[#214E9B]">Sign in</button></> : <>New to Auricity? <button onClick={() => setActiveView('register')} className="font-black text-[#214E9B]">Create an account</button></>}</div>
    {mode === 'signin' && <p className="mt-3 text-center text-[11px] text-slate-400">Password bhool gaye? Auricity support ko WhatsApp karein — admin naya password set kar dega.</p>}
  </div></div></div></div>;
};

function Field({ label, icon: Icon, value, onChange, placeholder, type = 'text', required = false }: any) { return <label className="block"><span className="text-xs font-black uppercase tracking-wider text-slate-600">{label}{required ? ' *' : ''}</span><div className="relative mt-2"><Icon className="absolute left-4 top-3.5 h-4 w-4 text-slate-400" /><input required={required} type={type} value={value} onChange={e => onChange(e.target.value)} placeholder={placeholder} className="w-full rounded-2xl border border-slate-200 py-3 pl-11 pr-4 text-sm outline-none focus:border-[#214E9B] focus:ring-4 focus:ring-blue-100" /></div></label>; }
