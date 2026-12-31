import React, { useEffect, useMemo, useState } from 'react';
import { AlertTriangle, Copy, FileText, IndianRupee, RefreshCw, Save, Search } from 'lucide-react';
import { useApp } from '../../../context/AppContext';
import { authFetch, postJson } from '../../../utils/apiStore';
import { AdminPayment, AdminPaymentState, dayText, getJson, paymentLabel, PaymentSettings, rupeeText } from '../../../utils/payments';

const box = 'bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-sm';
const input = 'mt-1 w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:outline-none focus:border-[#1E4FA8]';
const small = 'inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 disabled:opacity-50';

/** Admin: package payments with their GST bills, and the switch + bill details for online payment. */
export const PaymentsManager: React.FC = () => {
  const { showToast, projects } = useApp();
  const [state, setState] = useState<AdminPaymentState | null>(null);
  const [rows, setRows] = useState<AdminPayment[]>([]);
  const [form, setForm] = useState<PaymentSettings | null>(null);
  const [failed, setFailed] = useState(false);
  const [busy, setBusy] = useState('');
  const [q, setQ] = useState('');
  const [showUnpaid, setShowUnpaid] = useState(false);
  const [linking, setLinking] = useState<{ id: string; ids: string[] } | null>(null);

  const load = async () => {
    setBusy('load');
    const d = await getJson<AdminPaymentState & { value: AdminPayment[] }>('/api/payments');
    setBusy('');
    setFailed(!d);
    if (!d) return;
    const { value, ...rest } = d;
    setRows(value); setState(rest); setForm(f => f || rest.settings);
  };
  useEffect(() => { void load(); }, []);

  const save = async (patch: Partial<PaymentSettings>, done: string) => {
    setBusy('save');
    try {
      const r = await authFetch('/api/payments/settings', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(patch) });
      const d = await r.json().catch(() => ({}));
      if (!r.ok) showToast(d.error || 'Save nahi hua.', 'error');
      else { setState(d); setForm(d.settings); showToast(done, 'success'); window.dispatchEvent(new CustomEvent('auricity-packages-changed')); }
    } catch { showToast('Server se connect nahi ho paya.', 'error'); }
    setBusy('');
  };
  const check = async (p: AdminPayment) => {
    setBusy(p.id);
    const r = await postJson<{ payment?: AdminPayment }>(`/api/payments/${p.id}/check`, {});
    setBusy('');
    if (!r.ok || !r.data.payment) return showToast(r.data?.error || 'Check nahi ho paya.', 'error');
    setRows(prev => prev.map(x => (x.id === p.id ? r.data.payment! : x)));
    showToast(r.data.payment.status === 'created' ? 'Razorpay par is order ka payment abhi nahi mila.' : 'Status update ho gaya.', 'info');
  };
  const link = async () => {
    if (!linking) return;
    setBusy(linking.id);
    const r = await postJson<{ payment?: AdminPayment }>(`/api/payments/${linking.id}/projects`, { projectIds: linking.ids });
    setBusy('');
    if (!r.ok || !r.data.payment) return showToast(r.data?.error || 'Project nahi juda.', 'error');
    setRows(prev => prev.map(x => (x.id === linking.id ? r.data.payment! : x)));
    setLinking(null);
    showToast('Project jud gaya, package chalu hai.', 'success');
    window.dispatchEvent(new CustomEvent('auricity-auth-changed')); // reload projects with their new end date
  };
  const sample = async () => {
    const w = window.open('', '_blank');
    try {
      const r = await authFetch('/api/payments/sample-invoice');
      if (!r.ok || !w) throw new Error();
      w.location.href = URL.createObjectURL(new Blob([await r.text()], { type: 'text/html;charset=utf-8' }));
    } catch { w?.close(); showToast('Sample bill nahi khula.', 'error'); }
  };

  const shown = useMemo(() => {
    const t = q.trim().toLowerCase();
    return rows.filter(p => (showUnpaid || p.status !== 'created' || p.confirming)
      && (!t || `${p.customer.name} ${p.customer.company} ${p.customer.phone} ${p.customer.email} ${p.group} ${p.packageName} ${p.for} ${p.invoice?.number || ''} ${p.paymentId || ''}`.toLowerCase().includes(t)));
  }, [rows, q, showUnpaid]);
  const unpaid = rows.filter(p => p.status === 'created' && !p.confirming).length;

  if (!state || !form) return (
    <div className={box}>
      <h2 className="text-2xl font-black text-slate-900">Payments & GST Bills</h2>
      <p className="mt-2 text-sm text-slate-500">{failed ? 'Payments load nahi hue. Internet check karke dobara kholein.' : 'Load ho raha hai…'}</p>
    </div>
  );
  const f = (k: keyof PaymentSettings, label: string, hint?: string) => (
    <label className="block text-xs font-bold text-slate-700">{label}
      <input value={String(form[k] ?? '')} onChange={e => setForm({ ...form, [k]: e.target.value } as any)} className={input} />
      {hint && <span className="mt-1 block text-[10px] font-medium text-slate-500">{hint}</span>}
    </label>
  );

  return (
    <div className="space-y-5" id="payments-admin">
      <div className={box}>
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div>
            <h2 className="text-2xl font-black text-slate-900">Payments & GST Bills</h2>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">Website se aaye package payments. Har payment ka GST bill apne aap banta hai.</p>
          </div>
          <div className="flex items-center gap-2 shrink-0">
            <span id="payments-status" className={`rounded-full border px-3 py-1.5 text-xs font-black ${state.on ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'}`}>
              {state.on ? (state.mode === 'live' ? 'Chalu hai' : 'Chalu: TEST mode') : 'Band hai'}
            </span>
            {state.on
              ? <button type="button" disabled={busy === 'save'} onClick={() => window.confirm('Online payment band karein? Naye payment nahi aayenge.') && save({ enabled: false }, 'Online payment band ho gaya.')} className={small}>Band karein</button>
              : <button type="button" disabled={busy === 'save'} onClick={() => save({ enabled: true }, 'Online payment chalu ho gaya.')} className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white disabled:opacity-50">Chalu karein</button>}
          </div>
        </div>
        {state.on && state.mode === 'test' && <p className="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-bold text-amber-900">TEST mode: payment ke button sirf aapko (admin login ke saath) dikhte hain. Asli paise ke liye config.php mein rzp_live_ wali key daalein.</p>}
        {!state.on && state.problems.length > 0 && (
          <div className="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
            <p className="font-black flex items-center gap-1.5"><AlertTriangle className="h-4 w-4" /> Chalu karne se pehle:</p>
            <ul className="mt-1.5 list-disc pl-5 space-y-1 font-semibold">{state.problems.map(p => <li key={p}>{p}</li>)}</ul>
          </div>
        )}
        <div className="mt-4 grid grid-cols-2 gap-3">
          <div className="rounded-2xl bg-slate-50 border border-slate-100 p-4"><p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">Mila paisa (GST ke saath, refund hata kar)</p><p className="mt-1 text-xl font-black text-slate-900 flex items-center"><IndianRupee className="h-5 w-5" />{rupeeText(state.received).slice(1)}</p></div>
          <div className="rounded-2xl bg-slate-50 border border-slate-100 p-4"><p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">Payments</p><p className="mt-1 text-xl font-black text-slate-900">{state.count}</p></div>
        </div>
      </div>

      <div className={box}>
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative flex-1">
            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
            <input value={q} onChange={e => setQ(e.target.value)} placeholder="Naam, mobile, bill number…" className="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 text-sm bg-slate-50 outline-none focus:border-[#1E4FA8]" />
          </div>
          <button type="button" onClick={() => void load()} disabled={busy === 'load'} className={small}><RefreshCw className={`h-3.5 w-3.5 ${busy === 'load' ? 'animate-spin' : ''}`} /> Refresh</button>
        </div>
        {unpaid > 0 && <label className="mt-3 flex items-center gap-2 text-xs font-bold text-slate-600"><input type="checkbox" checked={showUnpaid} onChange={e => setShowUnpaid(e.target.checked)} /> Adhure payments bhi dikhayein ({unpaid})</label>}

        {shown.length === 0 ? <p className="mt-5 text-sm text-slate-500">Abhi koi payment nahi hai.</p> : (
          <div className="mt-4 space-y-3">
            {shown.map(p => {
              const act = p.activation;
              const warn = p.problem || (p.extraPayments.length ? `Is order par ${p.extraPayments.length + 1} baar paisa aaya. Razorpay dashboard se extra payment refund karein: ${p.extraPayments.join(', ')}` : '')
                || (p.status === 'paid' && act && (act.state === 'needs_project' || act.state === 'needs_admin') ? (act.state === 'needs_project' ? `Builder ka project "${p.for}" jodna baaki hai. Pehle Mega Projects mein project banayein, phir yahan jodein.` : act.message) : '');
              return (
                <div key={p.id} className="rounded-2xl border border-slate-200 p-4 space-y-2">
                  <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0">
                      <p className="text-sm font-black text-slate-900">{p.customer.company || p.customer.name} • {rupeeText(p.amount)}{p.tax && <span className="font-medium text-slate-500"> ({rupeeText(p.tax.taxable / 100)} + {rupeeText((p.tax.cgst + p.tax.sgst + p.tax.igst) / 100)} GST)</span>}{p.test && <span className="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-800">TEST</span>}</p>
                      <p className="text-xs text-slate-500"><span className="capitalize">{p.group}</span> {p.packageName}{p.for ? ` • ${p.for}` : ''} • {dayText(p.paidAt || p.createdAt)}{act?.until ? ` • ${dayText(act.until)} tak` : ''}</p>
                      <p className="text-xs text-slate-500">{p.customer.phone} • {p.customer.email}{p.customer.gstin ? ` • GSTIN ${p.customer.gstin}` : ''}</p>
                      {p.paymentId && <p className="text-[11px] text-slate-400 break-all">{p.paymentId}{p.method ? ` • ${p.method}` : ''}{p.refunded > 0 ? ` • refund ${rupeeText(p.refunded)}` : ''}</p>}
                      {p.status === 'created' && p.lastError && <p className="text-[11px] text-red-600">{p.lastError}</p>}
                    </div>
                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                      <span className={`rounded-full border px-2.5 py-1 text-[10px] font-black ${p.status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'}`}>{p.status === 'created' && !p.confirming ? 'Payment nahi hua' : paymentLabel[p.status]}</span>
                      {p.invoice && <a href={p.invoice.url} target="_blank" rel="noopener noreferrer" className={small}><FileText className="h-3.5 w-3.5" /> {p.invoice.number}</a>}
                      {(p.status === 'created' || p.status === 'review') && <button type="button" disabled={busy === p.id} onClick={() => void check(p)} className={small}>Razorpay se check karein</button>}
                      {p.group === 'builder' && p.status === 'paid' && linking?.id !== p.id && <button type="button" onClick={() => setLinking({ id: p.id, ids: p.projects })} className={small}>{p.projects.length ? 'Projects badlein' : 'Project jodein'}</button>}
                    </div>
                  </div>
                  {warn && <p className="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-bold text-amber-900">{warn}</p>}
                  {linking?.id === p.id && (
                    <div className="rounded-xl border border-blue-100 bg-blue-50 p-3 space-y-2">
                      <p className="text-xs font-bold text-slate-700">{p.projectLimit} project tak jud sakte hain. Din pehla project jodte hi shuru honge.</p>
                      <div className="max-h-44 overflow-y-auto space-y-1">
                        {projects.map(x => (
                          <label key={x.id} className="flex items-center gap-2 text-xs font-semibold text-slate-800">
                            <input type="checkbox" checked={linking.ids.includes(x.id)} onChange={e => setLinking({ ...linking, ids: e.target.checked ? [...linking.ids, x.id] : linking.ids.filter(i => i !== x.id) })} /> {x.name}
                          </label>
                        ))}
                      </div>
                      <div className="flex gap-2">
                        <button type="button" disabled={!linking.ids.length || linking.ids.length > p.projectLimit || busy === p.id} onClick={() => void link()} className="rounded-xl bg-[#1E4FA8] px-4 py-2 text-xs font-black text-white disabled:opacity-50">Jodein</button>
                        <button type="button" onClick={() => setLinking(null)} className={small}>Cancel</button>
                      </div>
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>

      <div className={box}>
        <h3 className="text-lg font-black text-slate-900">GST bill ki settings</h3>
        <p className="text-xs text-slate-500 mt-1">GST rate aur SAC code apne CA se pooch kar bharein. Badlav sirf naye bills par lagta hai, purane bill waise hi rehte hain.</p>
        <div className="mt-4 grid gap-4 sm:grid-cols-2">
          {f('gstRate', 'GST rate (%)', 'Ye GST har package ke price ke upar judta hai. Badalne par customer ka total turant badal jata hai.')}
          {f('sac', 'SAC code', '6 digit, 99 se shuru')}
          {f('businessName', 'Business ka naam')}
          {f('proprietor', 'Proprietor ka naam')}
          {f('gstin', 'GSTIN')}
          {f('prefix', 'Bill number ka prefix', `Bill number aisa banega: ${form.prefix || 'AUR'}/26-27/00001`)}
          {f('phone', 'Phone')}
          {f('email', 'Email')}
          <div className="sm:col-span-2">{f('address', 'Address')}</div>
          <div className="sm:col-span-2">{f('itemText', 'Bill par service ka naam')}</div>
        </div>
        <div className="mt-4 flex flex-wrap gap-2">
          <button type="button" disabled={busy === 'save'} onClick={() => { const { enabled, ...rest } = form; void save(rest, 'Settings save ho gayi.'); }} className="inline-flex items-center gap-1.5 rounded-xl bg-[#1E4FA8] px-5 py-2.5 text-xs font-black text-white disabled:opacity-50"><Save className="h-4 w-4" /> Save karein</button>
          <button type="button" onClick={() => void sample()} className={small}><FileText className="h-3.5 w-3.5" /> Sample bill dekhein</button>
        </div>
        <div className="mt-5 rounded-2xl border border-slate-100 bg-slate-50 p-4 text-xs text-slate-600 space-y-1.5">
          <p className="font-black text-slate-800">Razorpay webhook</p>
          <p>Razorpay Dashboard → Webhooks mein ye address daalein, events: payment.captured, payment.failed, order.paid, refund.processed.</p>
          <button type="button" onClick={() => { void navigator.clipboard?.writeText(state.webhookUrl).then(() => showToast('Address copy ho gaya.', 'success')); }} className="inline-flex items-center gap-1.5 font-bold text-[#1E4FA8] break-all text-left"><Copy className="h-3.5 w-3.5 shrink-0" /> {state.webhookUrl}</button>
          <p>Keys yahan nahi dikhti: wo sirf server ki api/config.php mein rehti hain.</p>
        </div>
      </div>
    </div>
  );
};
