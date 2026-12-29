import React, { useEffect, useState } from 'react';
import { FileText, ReceiptText } from 'lucide-react';
import { dayText, getJson, Payment, paymentLabel, rupeeText } from '../../utils/payments';

/** The signed-in person's package payments with their GST bills. Shows nothing until there is one. */
export const MyPayments: React.FC<{ className?: string }> = ({ className = '' }) => {
  const [rows, setRows] = useState<Payment[]>([]);
  useEffect(() => {
    let alive = true;
    const load = () => { void getJson<{ value: Payment[] }>('/api/payments/mine').then(d => { if (alive && d) setRows(d.value || []); }); };
    load();
    window.addEventListener('auricity-auth-changed', load);
    return () => { alive = false; window.removeEventListener('auricity-auth-changed', load); };
  }, []);
  if (!rows.length) return null;
  return (
    <section className={className} id="my-payments">
      <h2 className="mb-4 flex items-center gap-2 text-base font-black text-slate-900"><ReceiptText className="h-4 w-4 text-[#214E9B]" /> Payments & GST Bills</h2>
      <div className="space-y-3">
        {rows.map(p => (
          <div key={p.id} className="flex flex-col gap-3 rounded-2xl border border-slate-100 bg-slate-50 p-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0">
              <p className="text-sm font-black text-slate-900 capitalize">{p.group} {p.packageName} • {rupeeText(p.amount)}{p.test && <span className="ml-2 text-[10px] text-amber-700">TEST</span>}</p>
              <p className="text-xs text-slate-500">{dayText(p.paidAt || p.createdAt)}{p.for ? ` • ${p.for}` : ''}</p>
              {p.activation && <p className="text-[11px] font-bold text-[#214E9B]">{p.activation.state === 'active' ? `${dayText(p.activation.until)} tak valid` : p.activation.message}</p>}
            </div>
            <div className="flex items-center gap-2 shrink-0">
              <span className={`rounded-full border px-2.5 py-1 text-[10px] font-black ${p.status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'}`}>{paymentLabel[p.status]}</span>
              {p.invoice && <a href={p.invoice.url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-[#214E9B]"><FileText className="h-3.5 w-3.5" /> GST Bill</a>}
            </div>
          </div>
        ))}
      </div>
    </section>
  );
};
