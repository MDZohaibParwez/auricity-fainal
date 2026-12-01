import React, { useEffect, useRef } from 'react';
import { useApp } from '../../context/AppContext';
import { AuricityLogo } from '../common/AuricityLogo';
import {
  X,
  Home,
  Building2,
  KeyRound,
  BriefcaseBusiness,
  Wrench,
  Info,
  Mail,
  UserPlus,
  LogIn,
  Handshake,
} from 'lucide-react';

interface MobileMenuDrawerProps {
  isOpen: boolean;
  onClose: () => void;
}

type MenuItem = {
  label: string;
  view: string;
  icon: React.ComponentType<{ className?: string }>;
  suffix?: string;
};

const menuItems: MenuItem[] = [
  { label: 'Home', view: 'home', icon: Home },
  { label: 'Properties', view: 'properties', icon: Building2 },
  { label: 'Buy Flats', view: 'properties', icon: KeyRound },
  { label: 'Rent Homes', view: 'rentals', icon: Building2 },
  { label: 'Post Property', view: 'post-property', icon: Handshake, suffix: 'Free' },
  { label: 'Broker Desk', view: 'broker-landing', icon: BriefcaseBusiness },
  { label: 'Affiliate Partner Login', view: 'affiliate-login', icon: LogIn },
  { label: 'Services', view: 'services', icon: Wrench },
  { label: 'About Us', view: 'about', icon: Info },
  { label: 'Contact Us', view: 'contact', icon: Mail },
];

export const MobileMenuDrawer: React.FC<MobileMenuDrawerProps> = ({
  isOpen,
  onClose,
}) => {
  const { setActiveView, accountKind, logoutAccount } = useApp();
  const myPanelView = accountKind === 'broker' ? 'broker-dashboard' : accountKind === 'affiliate' ? 'affiliate-dashboard' : 'my-account';
  const previousScrollTop = useRef(0);

  useEffect(() => {
    if (!isOpen) return;

    previousScrollTop.current = window.scrollY;
    const body = document.body;
    const previous = {
      position: body.style.position,
      top: body.style.top,
      width: body.style.width,
      overflow: body.style.overflow,
    };

    body.style.position = 'fixed';
    body.style.top = `-${previousScrollTop.current}px`;
    body.style.width = '100%';
    body.style.overflow = 'hidden';

    return () => {
      body.style.position = previous.position;
      body.style.top = previous.top;
      body.style.width = previous.width;
      body.style.overflow = previous.overflow;
      window.scrollTo(0, previousScrollTop.current);
    };
  }, [isOpen]);

  if (!isOpen) return null;

  const navigate = (view: string) => {
    setActiveView(view);
    onClose();
  };

  return (
    <div
      className="fixed inset-0 z-50 bg-slate-950/40"
      role="dialog"
      aria-modal="true"
      aria-label="Mobile navigation"
    >
      <button
        type="button"
        className="absolute inset-0 cursor-default"
        onClick={onClose}
        aria-label="Close navigation menu"
      />

      <aside className="relative ml-auto flex h-full w-full max-w-sm flex-col bg-white shadow-2xl">
        <header className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <AuricityLogo variant="compact" size="sm" onClick={() => navigate('home')} />
          <button
            type="button"
            onClick={onClose}
            className="flex size-10 items-center justify-center rounded-full text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-950"
            aria-label="Close navigation menu"
          >
            <X aria-hidden="true" />
          </button>
        </header>

        <div className="border-b border-slate-200 px-5 py-3">
          <p className="text-xs font-semibold tracking-wide text-slate-500">
            0% Brokerage <span className="px-1 text-slate-300">|</span> 100% Trust
          </p>
        </div>

        <nav className="flex-1 overflow-y-auto px-4 py-3" aria-label="Mobile navigation links">
          <div className="flex flex-col">
            {menuItems.map(({ label, view, icon: Icon, suffix }) => (
              <button
                key={label}
                type="button"
                onClick={() => navigate(view)}
                className="flex min-h-12 items-center gap-3 border-b border-slate-100 px-3 text-left text-sm font-semibold text-slate-800 transition-colors hover:bg-slate-50"
              >
                <Icon className="size-5 text-[#1E4FA8]" aria-hidden="true" />
                <span>{label}</span>
                {suffix && <span className="ml-1 text-xs font-bold text-[#F2621E]">({suffix})</span>}
              </button>
            ))}
          </div>
        </nav>

        <div className="border-t border-slate-200 p-4">
          {accountKind ? (
          <div className="grid grid-cols-2 gap-3">
            <button
              type="button"
              onClick={() => navigate(myPanelView)}
              className="flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[#1E4FA8] px-3 text-sm font-bold text-white transition-colors hover:bg-[#173f89]"
            >
              <UserPlus className="size-4" aria-hidden="true" />
              My Account
            </button>
            <button
              type="button"
              onClick={() => { onClose(); logoutAccount(); }}
              className="flex min-h-11 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-bold text-slate-800 transition-colors hover:bg-slate-50"
            >
              <LogIn className="size-4" aria-hidden="true" />
              Logout
            </button>
          </div>
          ) : (
          <div className="grid grid-cols-2 gap-3">
            <button
              type="button"
              onClick={() => navigate('signin')}
              className="flex min-h-11 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-bold text-slate-800 transition-colors hover:bg-slate-50"
            >
              <LogIn className="size-4" aria-hidden="true" />
              Sign In
            </button>
            <button
              type="button"
              onClick={() => navigate('register')}
              className="flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[#1E4FA8] px-3 text-sm font-bold text-white transition-colors hover:bg-[#173f89]"
            >
              <UserPlus className="size-4" aria-hidden="true" />
              Register
            </button>
          </div>
          )}
        </div>
      </aside>
    </div>
  );
};

MobileMenuDrawer.displayName = 'MobileMenuDrawer';

export default MobileMenuDrawer;
