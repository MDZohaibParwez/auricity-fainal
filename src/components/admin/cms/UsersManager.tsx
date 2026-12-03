import React, { useEffect, useMemo, useState } from 'react';
import { KeyRound, Search, Trash2, UserRound } from 'lucide-react';
import { useApp } from '../../../context/AppContext';
import { fetchStore, postJson, deleteFromStore } from '../../../utils/apiStore';
import { passwordProblem } from '../../../utils/password';

type UserRecord = { id: string; name: string; email: string; phone: string; role?: string; createdAt?: string };

/** Admin list of website (owner / buyer) accounts. */
export const UsersManager: React.FC = () => {
  const { showToast, allProperties, leads } = useApp();
  const [users, setUsers] = useState<UserRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [q, setQ] = useState('');

  useEffect(() => {
    fetchStore<UserRecord[]>('auricity_account_registry')
      .then(v => setUsers(Array.isArray(v) ? v : []))
      .catch(() => showToast('Users load nahi hue', 'error'))
      .finally(() => setLoading(false));
  }, []);

  const filtered = useMemo(() => {
    const t = q.trim().toLowerCase();
    return users.filter(u => !t || `${u.name} ${u.email} ${u.phone}`.toLowerCase().includes(t));
  }, [users, q]);

  const resetPassword = async (u: UserRecord) => {
    const next = window.prompt(`Naya password — ${u.name} (min 8 characters, letter + number):`);
    if (!next) return;
    const weak = passwordProblem(next);
    if (weak) return showToast(weak, 'error');
    const r = await postJson('/api/auth/user/change-password', { id: u.id, newPassword: next });
    showToast(r.ok ? 'Password update ho gaya. User ko naya password bata dein.' : (r.data?.error || 'Password update nahi hua.'), r.ok ? 'success' : 'error');
  };

  const remove = async (u: UserRecord) => {
    if (!window.confirm(`"${u.name}" ka account delete karein? Unki listings website par rahengi.`)) return;
    if (await deleteFromStore('auricity_account_registry', u.id)) {
      setUsers(prev => prev.filter(x => x.id !== u.id));
      showToast('Account deleted', 'info');
    } else showToast('Delete nahi hua', 'error');
  };

  return (
    <div className="space-y-5">
      <div className="bg-white p-6 rounded-3xl border border-slate-200 shadow-sm">
        <h2 className="text-2xl font-black text-slate-900">Website Users (Owners / Buyers)</h2>
        <p className="text-xs sm:text-sm text-slate-500 mt-1">Register kiye hue owner accounts, unki listings aur enquiries. Password bhoolne par yahan se reset karein.</p>
        <div className="relative mt-4">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
          <input value={q} onChange={e => setQ(e.target.value)} placeholder="Search name, email, mobile…" className="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 text-sm bg-slate-50 outline-none focus:border-[#1E4FA8]" />
        </div>
      </div>

      {loading ? <p className="text-sm text-slate-500 px-2">Loading…</p> : filtered.length === 0 ? (
        <p className="text-sm text-slate-500 px-2">Abhi koi user registered nahi hai.</p>
      ) : (
        <div className="space-y-2">
          {filtered.map(u => {
            const listings = allProperties.filter((p: any) => p.ownerUserId === u.id).length;
            const enquiries = leads.filter((l: any) => l.submittedByUserId === u.id).length;
            return (
              <div key={u.id} className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="flex items-center gap-3 min-w-0">
                  <div className="w-10 h-10 rounded-xl bg-blue-50 text-[#1E4FA8] flex items-center justify-center shrink-0"><UserRound className="w-5 h-5" /></div>
                  <div className="min-w-0">
                    <p className="font-black text-slate-900 truncate">{u.name}</p>
                    <p className="text-xs text-slate-500 truncate">{u.email} • {u.phone} • Joined {String(u.createdAt || '').slice(0, 10)}</p>
                    <p className="text-[11px] text-slate-400">{listings} listings • {enquiries} enquiries • ID {u.id}</p>
                  </div>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <a href={`https://wa.me/${String(u.phone || '').replace(/\D/g, '').replace(/^(\d{10})$/, '91$1')}`} target="_blank" rel="noreferrer" className="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200">WhatsApp</a>
                  <button onClick={() => resetPassword(u)} className="px-3 py-1.5 rounded-lg bg-blue-50 text-[#1E4FA8] text-xs font-bold flex items-center gap-1"><KeyRound className="w-3.5 h-3.5" /> Reset Password</button>
                  <button onClick={() => remove(u)} className="px-2.5 py-1.5 rounded-lg bg-red-50 text-red-600 text-xs" title="Delete account"><Trash2 className="w-3.5 h-3.5" /></button>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
};
