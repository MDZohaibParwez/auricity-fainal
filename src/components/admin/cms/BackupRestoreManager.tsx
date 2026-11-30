import { authFetch } from '../../../utils/apiStore';
import React, { useRef, useState } from 'react';
import { useApp } from '../../../context/AppContext';
import { 
  Download, 
  Upload, 
  RotateCcw, 
  Database, 
  CheckCircle2, 
  AlertTriangle, 
  HardDrive, 
  FileJson, 
  ShieldAlert,
  Server
} from 'lucide-react';

export const BackupRestoreManager: React.FC = () => {
  const { 
    allProperties, 
    projects, 
    offers, 
    homePageConfig, 
    cmsPages, 
    navigationConfig, 
    settings, 
    realtors, 
    clubCardsConfig, 
    bannerAds, 
    cmsBlogs, 
    trainingBlogs, 
    knowledgeHubConfig, 
    leads, 
    serviceBookings, 
    contactPageConfig, 
    contactMessages,
    updateHomePageConfig,
    updateSettings,
    updateNavigationConfig,
    updateClubCardsConfig,
    updateContactPageConfig,
    showToast 
  } = useApp();

  const fileInputRef = useRef<HTMLInputElement>(null);
  const [restoring, setRestoring] = useState(false);
  const [resetConfirmOpen, setResetConfirmOpen] = useState(false);

  // 1. Export ALL website data (straight from the server database)
  const handleExportBackup = async () => {
    try {
      const res = await authFetch('/api/admin/backup');
      if (!res.ok) throw new Error(res.status === 403 ? 'Admin session expired — login again' : `Server error ${res.status}`);
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const downloadAnchor = document.createElement('a');
      downloadAnchor.href = url;
      downloadAnchor.download = `auricity-full-backup-${new Date().toISOString().slice(0, 10)}.json`;
      document.body.appendChild(downloadAnchor);
      downloadAnchor.click();
      downloadAnchor.remove();
      setTimeout(() => URL.revokeObjectURL(url), 5000);
      showToast('Full website backup downloaded!', 'success');
    } catch (err: any) {
      showToast(`Backup failed: ${err?.message || 'unknown error'}`, 'error');
    }
  };

  // 2. Restore website data from a backup file (writes to the server database)
  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (!window.confirm('Backup restore karne se file mein jo data hai wo current data ko REPLACE kar dega. Continue?')) {
      e.target.value = '';
      return;
    }

    setRestoring(true);
    const reader = new FileReader();
    reader.onload = async (event) => {
      try {
        const parsed = JSON.parse(event.target?.result as string);
        if (!parsed || typeof parsed !== 'object') throw new Error('Invalid JSON format');
        const res = await authFetch('/api/admin/restore', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(parsed),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data?.error || `Server error ${res.status}`);
        if (!data.restored?.length) throw new Error('File mein koi Auricity data nahi mila');
        showToast(`Backup restored (${data.restored.length} sections). Reloading...`, 'success');
        setTimeout(() => window.location.reload(), 1200);
      } catch (err: any) {
        showToast(`Restore failed: ${err.message || 'Invalid file format'}`, 'error');
        setRestoring(false);
      }
    };
    reader.readAsText(file);
    e.target.value = '';
  };

  // 3. Reset website content (pages, menus, banners, theme...) to defaults.
  // Properties, leads, bookings, messages and accounts are NOT touched.
  const handleFactoryReset = async () => {
    try {
      const res = await authFetch('/api/admin/reset-content', { method: 'POST' });
      if (!res.ok) throw new Error(`Server error ${res.status}`);
      [
        'auricity_projects', 'auricity_offers', 'auricity_home_page_config', 'auricity_cms_pages', 'auricity_nav_config',
        'auricity_realtors', 'auricity_club_cards', 'auricity_banner_ads', 'auricity_cms_blogs', 'auricity_training_blogs',
        'auricity_contact_page_config', 'auricity_theme_config', 'auricity_media_library', 'auricity_knowledge_hub_config',
        'auricity_offer_categories', 'auricity_offers_page_config', 'auricity_custom_services',
      ].forEach(k => { try { localStorage.removeItem(k); } catch {} });
      showToast('Website content restored to defaults (properties & leads kept). Reloading...', 'info');
      setResetConfirmOpen(false);
      setTimeout(() => window.location.reload(), 1000);
    } catch (err) {
      showToast('Failed to reset defaults', 'error');
    }
  };

  return (
    <div className="space-y-6">
      {/* Hidden File Input for Restore */}
      <input 
        ref={fileInputRef} 
        type="file" 
        accept=".json,application/json" 
        className="hidden" 
        onChange={handleFileChange} 
      />

      <div className="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-2">
        <div className="flex items-center gap-2">
          <Database className="w-5 h-5 text-[#1E4FA8]" />
          <span className="text-[10px] font-black uppercase text-blue-700 tracking-wider">Data Administration</span>
        </div>
        <h2 className="text-2xl font-black text-slate-900">Backup, Restore & Data Health</h2>
        <p className="text-xs sm:text-sm text-slate-500 max-w-2xl">
          Safeguard your website database. Export full JSON snapshots, restore anytime, or reset to verified seed data.
        </p>
      </div>

      {/* Main Operations Cards */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
        {/* Export Backup Card */}
        <div className="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm flex flex-col justify-between space-y-4">
          <div className="space-y-2">
            <div className="w-12 h-12 rounded-2xl bg-blue-50 text-[#1E4FA8] flex items-center justify-center">
              <Download className="w-6 h-6" />
            </div>
            <h3 className="font-black text-base text-slate-900">Export Full JSON Backup</h3>
            <p className="text-xs text-slate-500">
              Downloads a timestamped JSON file containing all properties, RERA projects, home services, blog posts, leads, and CMS sections.
            </p>
          </div>
          <button
            onClick={handleExportBackup}
            className="w-full py-3 rounded-2xl bg-[#1E4FA8] hover:bg-blue-700 text-white font-black text-xs flex items-center justify-center gap-2 shadow-lg transition-all"
          >
            <Download className="w-4 h-4" /> Download Backup (.json)
          </button>
        </div>

        {/* Restore Backup Card */}
        <div className="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm flex flex-col justify-between space-y-4">
          <div className="space-y-2">
            <div className="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-700 flex items-center justify-center">
              <Upload className="w-6 h-6" />
            </div>
            <h3 className="font-black text-base text-slate-900">Restore from JSON File</h3>
            <p className="text-xs text-slate-500">
              Upload any previous Auricity backup file to instantly restore your entire website state and persist it across all visitors.
            </p>
          </div>
          <button
            disabled={restoring}
            onClick={() => fileInputRef.current?.click()}
            className="w-full py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs flex items-center justify-center gap-2 shadow-lg disabled:opacity-50 transition-all"
          >
            <Upload className="w-4 h-4" /> {restoring ? 'Restoring…' : 'Select Backup File'}
          </button>
        </div>

        {/* Factory Reset Card */}
        <div className="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm flex flex-col justify-between space-y-4">
          <div className="space-y-2">
            <div className="w-12 h-12 rounded-2xl bg-red-50 text-red-600 flex items-center justify-center">
              <RotateCcw className="w-6 h-6" />
            </div>
            <h3 className="font-black text-base text-slate-900">Reset to Factory Defaults</h3>
            <p className="text-xs text-slate-500">
              Website ka design/content (pages, menu, banners, theme, projects, blogs) default par wapas. Properties, leads, bookings, messages aur accounts safe rehte hain.
            </p>
          </div>
          <button
            onClick={() => setResetConfirmOpen(true)}
            className="w-full py-3 rounded-2xl bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 font-black text-xs flex items-center justify-center gap-2 transition-all"
          >
            <ShieldAlert className="w-4 h-4" /> Factory Reset
          </button>
        </div>
      </div>

      {/* Database Breakdown & Item Count */}
      <div className="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm space-y-4">
        <h4 className="font-black text-sm text-slate-900 flex items-center gap-2">
          <Server className="w-4 h-4 text-blue-600" /> Database Live Object Counts
        </h4>
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-100">
            <span className="text-slate-400 block font-bold">Properties</span>
            <span className="text-lg font-black text-slate-900">{allProperties.length}</span>
          </div>
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-100">
            <span className="text-slate-400 block font-bold">Mega Projects</span>
            <span className="text-lg font-black text-slate-900">{projects.length}</span>
          </div>
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-100">
            <span className="text-slate-400 block font-bold">Promotional Offers</span>
            <span className="text-lg font-black text-slate-900">{offers.length}</span>
          </div>
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-100">
            <span className="text-slate-400 block font-bold">Verified Realtors</span>
            <span className="text-lg font-black text-slate-900">{realtors.length}</span>
          </div>
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-100">
            <span className="text-slate-400 block font-bold">Banner Ads</span>
            <span className="text-lg font-black text-slate-900">{bannerAds.length}</span>
          </div>
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-100">
            <span className="text-slate-400 block font-bold">Customer Leads</span>
            <span className="text-lg font-black text-slate-900">{leads.length}</span>
          </div>
        </div>
      </div>

      {/* Confirmation Modal for Reset */}
      {resetConfirmOpen && (
        <div className="fixed inset-0 z-[140] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl p-6 max-w-md w-full shadow-2xl space-y-4 border border-slate-200">
            <div className="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto">
              <AlertTriangle className="w-6 h-6" />
            </div>
            <div className="text-center space-y-1">
              <h3 className="text-lg font-black text-slate-900">Are you absolutely sure?</h3>
              <p className="text-xs text-slate-500">
                Pages, menu, banners, theme, projects aur blogs default par reset ho jayenge (properties, leads aur accounts nahi hatenge). Pehle JSON backup download kar lein.
              </p>
            </div>
            <div className="flex gap-2 pt-2">
              <button
                onClick={() => setResetConfirmOpen(false)}
                className="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                onClick={handleFactoryReset}
                className="flex-1 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-black text-xs shadow-md"
              >
                Yes, Reset Everything
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
