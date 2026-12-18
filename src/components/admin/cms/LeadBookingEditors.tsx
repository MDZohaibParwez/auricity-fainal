import React, { useState } from 'react';
import { X, CheckCircle2 } from 'lucide-react';
import { useApp } from '../../../context/AppContext';
import type { ServiceBookingRecord } from '../../../context/AppContext';
import type { Lead } from '../../../types';
import { SelectWithCustom } from '../common/SelectWithCustom';

const inputCls = 'mt-1 w-full border border-slate-200 rounded-xl px-3 py-2 text-sm';
const labelCls = 'block text-xs font-black text-slate-700';

const ModalShell: React.FC<{ title: string; subtitle: string; onClose: () => void; onSave: () => void; saveLabel: string; children: React.ReactNode }> = ({ title, subtitle, onClose, onSave, saveLabel, children }) => (
  <div className="fixed inset-0 z-[120] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-3 sm:p-5 overflow-y-auto">
    <div className="bg-white w-full max-w-2xl rounded-3xl shadow-2xl border border-slate-200 max-h-[90vh] flex flex-col overflow-hidden my-auto animate-in fade-in zoom-in-95 duration-200">
      <div className="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
        <div>
          <h3 className="text-lg font-black text-slate-900">{title}</h3>
          <p className="text-xs text-slate-500">{subtitle}</p>
        </div>
        <button type="button" onClick={onClose} className="w-8 h-8 rounded-full bg-slate-200 hover:bg-slate-300 text-slate-700 flex items-center justify-center">
          <X className="w-4 h-4" />
        </button>
      </div>
      <form onSubmit={e => { e.preventDefault(); onSave(); }} className="flex-1 overflow-y-auto p-5 space-y-4">
        {children}
        <div className="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
          <button type="button" onClick={onClose} className="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50">Cancel</button>
          <button type="submit" className="px-6 py-2.5 rounded-xl bg-[#1E4FA8] text-white text-xs font-black shadow-lg hover:bg-blue-700 flex items-center gap-1.5">
            <CheckCircle2 className="w-4 h-4" />{saveLabel}
          </button>
        </div>
      </form>
    </div>
  </div>
);

export const LEAD_STATUS_OPTIONS = [
  { value: 'new', label: 'New Inquiry' },
  { value: 'contacted', label: 'Contacted' },
  { value: 'site_visit_scheduled', label: 'Site Visit Scheduled' },
  { value: 'negotiation', label: 'Negotiation' },
  { value: 'closed', label: 'Deal Closed' },
  { value: 'lost', label: 'Lost' },
];

/** Add a new lead by hand, or edit any field of an existing one. */
export const LeadFormModal: React.FC<{ lead: Lead | null; onClose: () => void }> = ({ lead, onClose }) => {
  const { addLead, updateLead, localitiesList, showToast } = useApp();
  const [f, setF] = useState<Partial<Lead>>(() => lead ? { ...lead } : {
    name: '', phone: '', email: '', propertyTitle: '', preferredLocality: '', budget: '', message: '', status: 'new', source: 'Direct Call',
  });
  const set = (k: keyof Lead, v: any) => setF(prev => ({ ...prev, [k]: v }));

  const save = () => {
    if (!String(f.name || '').trim()) return showToast('Please enter the customer name', 'error');
    if (!String(f.phone || '').trim()) return showToast('Please enter the phone number', 'error');
    const clean: Partial<Lead> = {
      ...f,
      name: String(f.name).trim(),
      phone: String(f.phone).trim(),
      email: String(f.email || '').trim(),
    };
    if (lead) {
      updateLead(lead.id, clean);
      showToast('Lead updated', 'success');
    } else {
      addLead({ ...(clean as any), status: clean.status || 'new' });
      showToast('Lead added', 'success');
    }
    onClose();
  };

  return (
    <ModalShell title={lead ? 'Edit Lead' : 'Add New Lead'} subtitle="Buyer / inquiry ki details yahan bharein ya badlein." onClose={onClose} onSave={save} saveLabel={lead ? 'Save Changes' : 'Add Lead'}>
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label className={labelCls}>Customer Name *</label><input className={inputCls} value={f.name || ''} onChange={e => set('name', e.target.value)} placeholder="e.g. Ramesh Patil" /></div>
        <div><label className={labelCls}>Phone Number *</label><input className={inputCls} value={f.phone || ''} onChange={e => set('phone', e.target.value)} placeholder="+91 98XXXXXXXX" /></div>
        <div><label className={labelCls}>Email</label><input className={inputCls} value={f.email || ''} onChange={e => set('email', e.target.value)} placeholder="optional" /></div>
        <div><label className={labelCls}>Status</label>
          <SelectWithCustom className={inputCls} value={String(f.status || 'new')} onChange={v => set('status', v)} options={LEAD_STATUS_OPTIONS} placeholder="e.g. Call back on Monday" />
        </div>
        <div className="sm:col-span-2"><label className={labelCls}>Property / Project Interested In</label><input className={inputCls} value={f.propertyTitle || ''} onChange={e => set('propertyTitle', e.target.value)} placeholder="e.g. Hiranya Enclave 2 BHK" /></div>
        <div><label className={labelCls}>Preferred Locality</label>
          <input className={inputCls} list="lead-locality-options" value={f.preferredLocality || ''} onChange={e => set('preferredLocality', e.target.value)} placeholder="Choose or type" />
          <datalist id="lead-locality-options">{localitiesList.map(l => <option key={l} value={l} />)}</datalist>
        </div>
        <div><label className={labelCls}>Budget</label><input className={inputCls} value={f.budget || ''} onChange={e => set('budget', e.target.value)} placeholder="e.g. 25 - 35 Lakh" /></div>
        <div><label className={labelCls}>Source</label><input className={inputCls} value={f.source || ''} onChange={e => set('source', e.target.value)} placeholder="e.g. Direct Call, Walk-in, Facebook" /></div>
        <div><label className={labelCls}>Site Visit Date</label><input type="date" className={inputCls} value={f.siteVisitDate || ''} onChange={e => set('siteVisitDate', e.target.value)} /></div>
        <div className="sm:col-span-2"><label className={labelCls}>Message / Notes</label><textarea rows={3} className={inputCls + ' resize-none'} value={f.message || ''} onChange={e => set('message', e.target.value)} /></div>
      </div>
    </ModalShell>
  );
};

export const BOOKING_STATUS_OPTIONS: Array<{ value: ServiceBookingRecord['status']; label: string }> = [
  { value: 'new', label: 'New' },
  { value: 'contacted', label: 'Contacted' },
  { value: 'in_progress', label: 'In Progress' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
];

/** Add a service booking by hand (phone / walk-in order), or edit an existing one. */
export const BookingFormModal: React.FC<{ booking: ServiceBookingRecord | null; onClose: () => void }> = ({ booking, onClose }) => {
  const { addServiceBooking, updateServiceBooking, serviceBookings, localitiesList, showToast } = useApp();
  const [f, setF] = useState<ServiceBookingRecord>(() => booking ? { ...booking } : {
    serviceId: '', serviceTitle: '', userName: '', userPhone: '', locality: '', date: '', timeSlot: '', notes: '', status: 'new',
  });
  const set = (k: keyof ServiceBookingRecord, v: any) => setF(prev => ({ ...prev, [k]: v }));
  const serviceNames = Array.from(new Set(serviceBookings.map(b => b.serviceTitle).filter(Boolean)));

  const save = () => {
    if (!f.serviceTitle.trim()) return showToast('Please enter the service name', 'error');
    if (!f.userName.trim()) return showToast('Please enter the customer name', 'error');
    if (!f.userPhone.trim()) return showToast('Please enter the phone number', 'error');
    const clean = { ...f, serviceTitle: f.serviceTitle.trim(), userName: f.userName.trim(), userPhone: f.userPhone.trim(), serviceId: f.serviceId || f.serviceTitle.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-') };
    if (booking?.id) {
      updateServiceBooking(booking.id, clean);
      showToast('Booking updated', 'success');
    } else {
      addServiceBooking(clean, { silent: true });
      showToast('Booking added', 'success');
    }
    onClose();
  };

  return (
    <ModalShell title={booking ? 'Edit Service Booking' : 'Add Service Booking'} subtitle="Phone ya walk-in order bhi yahan se jod sakte hain." onClose={onClose} onSave={save} saveLabel={booking ? 'Save Changes' : 'Add Booking'}>
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div className="sm:col-span-2"><label className={labelCls}>Service *</label>
          <input className={inputCls} list="booking-service-options" value={f.serviceTitle} onChange={e => set('serviceTitle', e.target.value)} placeholder="e.g. Packers & Movers, Painting" />
          <datalist id="booking-service-options">{serviceNames.map(n => <option key={n} value={n} />)}</datalist>
        </div>
        <div><label className={labelCls}>Customer Name *</label><input className={inputCls} value={f.userName} onChange={e => set('userName', e.target.value)} /></div>
        <div><label className={labelCls}>Phone Number *</label><input className={inputCls} value={f.userPhone} onChange={e => set('userPhone', e.target.value)} placeholder="+91 98XXXXXXXX" /></div>
        <div><label className={labelCls}>Locality</label>
          <input className={inputCls} list="booking-locality-options" value={f.locality} onChange={e => set('locality', e.target.value)} placeholder="Choose or type" />
          <datalist id="booking-locality-options">{localitiesList.map(l => <option key={l} value={l} />)}</datalist>
        </div>
        <div><label className={labelCls}>Status</label>
          <select className={inputCls} value={f.status} onChange={e => set('status', e.target.value)}>
            {BOOKING_STATUS_OPTIONS.map(o => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        </div>
        <div><label className={labelCls}>Date</label><input type="date" className={inputCls} value={f.date} onChange={e => set('date', e.target.value)} /></div>
        <div><label className={labelCls}>Time Slot</label><input className={inputCls} value={f.timeSlot || ''} onChange={e => set('timeSlot', e.target.value)} placeholder="e.g. 10 AM - 12 PM" /></div>
        <div className="sm:col-span-2"><label className={labelCls}>Notes</label><textarea rows={3} className={inputCls + ' resize-none'} value={f.notes || ''} onChange={e => set('notes', e.target.value)} /></div>
      </div>
    </ModalShell>
  );
};
