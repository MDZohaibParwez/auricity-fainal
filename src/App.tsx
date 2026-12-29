import React, { useState, useEffect, useLayoutEffect, lazy, Suspense } from 'react';
import { AppProvider, useApp } from './context/AppContext';
import { ThemeProvider } from './context/ThemeContext';
import { Navbar } from './components/layout/Navbar';
import { Footer } from './components/layout/Footer';
import { CategoryPills } from './components/layout/CategoryPills';
import { BottomStickyBar } from './components/layout/BottomStickyBar';

// 19 Complete Home Sections
import { HomePageCanvas } from './components/home/HomePageCanvas';

// Full Sub-Pages / Views
// Only HomePageCanvas loads eagerly — it's what every first-time visitor
// sees. Everything else below used to be a top-level static import, which
// meant a visitor who only ever looks at the homepage was still downloading
// the code for property listings, the services catalog, the AI valuator,
// the broker hub, every CMS admin screen, etc. before first paint. Routing
// them all through React.lazy() means each one is only fetched the moment
// its route is actually opened.
const PropertyListingsView = lazy(() => import('./components/properties/PropertyListingsView').then(m => ({ default: m.PropertyListingsView })));
const PackagesView = lazy(() => import('./components/packages/PackagesView').then(m => ({ default: m.PackagesView })));
const PostPropertyView = lazy(() => import('./components/properties/PostPropertyView').then(m => ({ default: m.PostPropertyView })));
const HomeServicesView = lazy(() => import('./components/services/HomeServicesView').then(m => ({ default: m.HomeServicesView })));
const ServiceProviderPortal = lazy(() => import('./components/services/ServiceProviderPortal').then(m => ({ default: m.ServiceProviderPortal })));
const ProjectsListingsView = lazy(() => import('./components/projects/ProjectsListingsView').then(m => ({ default: m.ProjectsListingsView })));
const SuperAdminHub = lazy(() => import('./components/admin/SuperAdminHub').then(m => ({ default: m.SuperAdminHub })));
const BrokerHub = lazy(() => import('./components/broker/BrokerHub').then(m => ({ default: m.BrokerHub })));
const BrokerPortal = lazy(() => import('./components/broker/BrokerPortal').then(m => ({ default: m.BrokerPortal })));
const BrokerLogin = lazy(() => import('./components/broker/BrokerLogin').then(m => ({ default: m.BrokerLogin })));
const AffiliatePortal = lazy(() => import('./components/affiliate/AffiliatePortal').then(m => ({ default: m.AffiliatePortal })));
const AffiliateLogin = lazy(() => import('./components/affiliate/AffiliateLogin').then(m => ({ default: m.AffiliateLogin })));
const AffiliateDashboardView = lazy(() => import('./components/affiliate/AffiliateDashboardView').then(m => ({ default: m.AffiliateDashboardView })));
const AIValuatorView = lazy(() => import('./components/ai/AIValuatorView').then(m => ({ default: m.AIValuatorView })));
const BrokerKnowledgeHubView = lazy(() => import('./components/broker/BrokerKnowledgeHubView').then(m => ({ default: m.BrokerKnowledgeHubView })));
const KnowledgeHubView = lazy(() => import('./components/knowledge/KnowledgeHubView').then(m => ({ default: m.KnowledgeHubView })));
const RealtorsDirectoryView = lazy(() => import('./components/properties/RealtorsDirectoryView').then(m => ({ default: m.RealtorsDirectoryView })));
const LegalPageView = lazy(() => import('./components/about/LegalPageView').then(m => ({ default: m.LegalPageView })));
const RealtorProfileView = lazy(() => import('./components/properties/RealtorProfileView').then(m => ({ default: m.RealtorProfileView })));
const AboutUsView = lazy(() => import('./components/about/AboutUsView').then(m => ({ default: m.AboutUsView })));
const PropertyDetailView = lazy(() => import('./components/properties/PropertyDetailView').then(m => ({ default: m.PropertyDetailView })));
const ServiceDetailView = lazy(() => import('./components/services/ServiceDetailView').then(m => ({ default: m.ServiceDetailView })));
const CmsPageView = lazy(() => import('./components/common/CmsPageView').then(m => ({ default: m.CmsPageView })));
const PolicyPageView = lazy(() => import('./components/about/PolicyPageView').then(m => ({ default: m.PolicyPageView })));
const ContactPage = lazy(() => import('./components/contact/ContactPage').then(m => ({ default: m.ContactPage })));
const MyAccountView = lazy(() => import('./components/account/MyAccountView').then(m => ({ default: m.MyAccountView })));
const AccountAuthPortal = lazy(() => import('./components/auth/AccountAuthPortal').then(m => ({ default: m.AccountAuthPortal })));

// Common Overlays & Modals
import { ToastContainer } from './components/common/ToastContainer';
import { SuperAdminPinModal } from './components/common/SuperAdminPinModal';
import { IconSystemModal } from './components/common/IconSystemModal';
import { FeaturesQuickMenuModal } from './components/common/FeaturesQuickMenuModal';
import { EMICalculatorModal } from './components/common/EMICalculatorModal';
import { AffiliateModal } from './components/common/AffiliateModal';
import { AdvertiseModal } from './components/common/AdvertiseModal';
import { POLICIES, policyOfView } from './data/policies';

const PageLoadingSkeleton: React.FC = () => (
  <div className="min-h-[45vh] bg-[var(--background)] px-4 py-10" role="status" aria-live="polite" aria-label="Loading page">
    <div className="mx-auto max-w-7xl animate-pulse space-y-5">
      <div className="h-8 w-56 rounded-xl bg-slate-200/80" />
      <div className="h-4 w-96 max-w-full rounded bg-slate-200/70" />
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {[0,1,2].map(i => <div key={i} className="h-52 rounded-3xl border border-slate-200 bg-slate-100/80" />)}
      </div>
    </div>
  </div>
);

/** Admin pages render only after a successful PIN login. */
const AdminGate: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { activeRole, setShowPinModal, setActiveView } = useApp();
  if (activeRole === 'admin') return <>{children}</>;
  return (
    <div className="min-h-[60vh] flex items-center justify-center p-6">
      <div className="max-w-sm w-full rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-sm space-y-4">
        <h1 className="text-xl font-black text-slate-900">Admin login required</h1>
        <p className="text-sm text-slate-600">Ye page sirf Super Admin ke liye hai. PIN daal kar login karein.</p>
        <div className="flex gap-2">
          <button onClick={() => setShowPinModal(true)} className="flex-1 rounded-2xl bg-[#102B59] px-5 py-3 text-sm font-black text-white">Enter PIN</button>
          <button onClick={() => setActiveView('home')} className="flex-1 rounded-2xl border border-slate-200 px-5 py-3 text-sm font-black text-slate-800">Home</button>
        </div>
      </div>
    </div>
  );
};

const AppContent: React.FC = () => {
  const { activeView, setActiveView, cmsPages, selectedPropertyId, selectedProjectId, selectedServiceId } = useApp();

  // Page <title> and meta description come from Admin → Pages Content (SEO fields).
  useEffect(() => {
    if (activeView === 'property-detail' || activeView === 'project-detail') return; // the listing sets its own title
    const alias: Record<string, string> = {
      rentals: 'properties', pgs: 'properties', commercial: 'properties', plots: 'properties',
      'knowledge-hub': 'blogs',
      'buyers-guide': 'blogs',
      'trends-news': 'blogs',
    };
    const page = cmsPages?.[alias[activeView] || activeView];
    const policy = policyOfView(activeView);
    const fallbackTitle = policy ? `${POLICIES[policy].title} | Auricity` : 'Auricity — 0% Brokerage | 100% Trust Real Estate Sambhajinagar';
    document.title = page?.metaTitle?.trim() || fallbackTitle;
    const desc = page?.metaDescription?.trim();
    const meta = document.querySelector('meta[name="description"]');
    if (meta && desc) meta.setAttribute('content', desc);
  }, [activeView, cmsPages]);
  const [iconModalOpen, setIconModalOpen] = useState(false);
  const [featuresMenuOpen, setFeaturesMenuOpen] = useState(false);
  const [emiModalOpen, setEmiModalOpen] = useState(false);
  const [affiliateModalOpen, setAffiliateModalOpen] = useState(false);
  const [advertiseModalOpen, setAdvertiseModalOpen] = useState(false);

  // SPA navigation must always start at the top of the destination page.
  // Disable browser restoration and reset both the document and scrolling
  // elements synchronously so footer/menu navigation cannot reveal a stale
  // scroll position or leave a blank block above the new view on mobile.
  useLayoutEffect(() => {
    try { window.history.scrollRestoration = 'manual'; } catch {}

    const resetScroll = () => {
      window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
      document.documentElement.scrollTop = 0;
      document.body.scrollTop = 0;
    };

    resetScroll();
    const frame = requestAnimationFrame(resetScroll);
    return () => cancelAnimationFrame(frame);
  }, [activeView, selectedPropertyId, selectedProjectId, selectedServiceId]);

  useEffect(() => {
    try { window.history.scrollRestoration = 'manual'; } catch {}
  }, []);

  useEffect(() => {
    if (activeView === 'offers' || activeView === 'offer-detail' || activeView.startsWith('offer-detail:')) {
      setActiveView('home');
    }
  }, [activeView, setActiveView]);

  return (
    <div className="min-h-screen bg-[var(--background)] text-[var(--text-primary)] flex flex-col font-sans transition-colors duration-200 pb-16 md:pb-0">
      
      {/* 1. Navbar: Global Clean Multi-level Navigation Header */}
      <Navbar 
        onOpenFeaturesMenu={() => setFeaturesMenuOpen(true)}
        onOpenEMIModal={() => setEmiModalOpen(true)}
      />

      {/* 2. Category bar / pills: Clean 10 Category Sub-Navigation Bar */}
      <CategoryPills 
        onOpenFeaturesMenu={() => setFeaturesMenuOpen(true)}
        onOpenEMIModal={() => setEmiModalOpen(true)}
      />

      {/* Dynamic View Routing */}
      <main className="flex-1 w-full max-w-full overflow-x-clip">
        <Suspense fallback={<PageLoadingSkeleton />}>
        {activeView === 'home' && (
          <HomePageCanvas
            onOpenEMIModal={() => setEmiModalOpen(true)}
            onOpenAffiliateModal={() => setActiveView('affiliate-landing')}
            onOpenAdvertiseModal={() => setAdvertiseModalOpen(true)}
          />
        )}

        {activeView === 'properties' && (
          <PropertyListingsView titleOverride="Properties for Sale in Chhatrapati Sambhajinagar" />
        )}

        {activeView.startsWith('locality-detail:') && (
          <PropertyListingsView localityFilter={decodeURIComponent(activeView.slice('locality-detail:'.length))} />
        )}

        {activeView === 'projects' && (<ProjectsListingsView />)}

        {activeView === 'commercial' && (
          <PropertyListingsView categoryFilter="commercial" titleOverride="Commercial Shops, Showrooms & Offices in Sambhajinagar" />
        )}

        {activeView === 'plots' && (
          <PropertyListingsView categoryFilter="plots" titleOverride="NA Plots & Sanctioned Land Parcels in Sambhajinagar" />
        )}

        {activeView === 'rentals' && (
          <PropertyListingsView typeFilter="rent" titleOverride="Direct Owner Rental Homes in Sambhajinagar" />
        )}

        {activeView === 'pgs' && (
          <PropertyListingsView typeFilter="pg" titleOverride="PG, Hostels & Co-Living in Sambhajinagar" />
        )}

        {activeView === 'about' && (
          <AboutUsView />
        )}

        {(activeView === 'property-detail' || activeView === 'project-detail') && (
          <PropertyDetailView />
        )}

        {activeView === 'service-detail' && (
          <ServiceDetailView />
        )}

        {activeView === 'services' && (<HomeServicesView />)}

        {activeView === 'service-provider' && (<ServiceProviderPortal mode="landing" />)}
        {activeView === 'service-provider-register' && (<ServiceProviderPortal mode="register" />)}
        {activeView === 'service-provider-status' && (<ServiceProviderPortal mode="status" />)}
        {activeView === 'service-provider-admin' && (<AdminGate><ServiceProviderPortal mode="admin" /></AdminGate>)}


        {activeView === 'blogs' && (
          <KnowledgeHubView />
        )}

        {activeView === 'contact' && <ContactPage />}

        {activeView === 'register' && <AccountAuthPortal mode="register" />}
        {activeView === 'my-account' && <MyAccountView />}
        {activeView === 'packages' && <PackagesView />}
        {activeView === 'signin' && <AccountAuthPortal mode="signin" />}

        {activeView === 'legal' && (
          <LegalPageView />
        )}
        {policyOfView(activeView) && <PolicyPageView policy={policyOfView(activeView)!} />}

        {activeView === 'valuator' && (
          <AIValuatorView />
        )}

        {activeView === 'post-property' && (
          <PostPropertyView />
        )}

        {activeView === 'realtors' && (
          <RealtorsDirectoryView />
        )}

        {activeView === 'realtor-profile' && (
          <RealtorProfileView />
        )}

        {activeView === 'knowledge-hub' && (
          <KnowledgeHubView />
        )}
        {activeView === 'buyers-guide' && <KnowledgeHubView category="buyers" />}
        {activeView === 'trends-news' && <KnowledgeHubView category="trends" />}

        {activeView === 'broker-knowledge-hub' && (
          <BrokerKnowledgeHubView />
        )}

        {activeView === 'admin-hub' && (
          <AdminGate><SuperAdminHub /></AdminGate>
        )}

        {activeView === 'broker-hub' && (
          <BrokerHub />
        )}

        {activeView === 'broker-landing' && <BrokerPortal mode="landing" />}
        {activeView === 'broker-register' && <BrokerPortal mode="register" />}
        {activeView === 'broker-login' && <BrokerLogin />}
        {activeView === 'broker-status' && <BrokerPortal mode="status" />}
        {activeView === 'broker-dashboard' && <BrokerPortal mode="dashboard" />}
        {activeView === 'broker-admin' && <AdminGate><BrokerPortal mode="admin" /></AdminGate>}

        {activeView === 'affiliate-landing' && <AffiliatePortal mode="landing" />}
        {activeView === 'affiliate-register' && <AffiliatePortal mode="register" />}
        {activeView === 'affiliate-login' && <AffiliateLogin />}
        {activeView === 'affiliate-dashboard' && <AffiliateDashboardView />}
        {activeView === 'affiliate-status' && <AffiliatePortal mode="status" />}
        {activeView === 'affiliate-admin' && <AdminGate><AffiliatePortal mode="admin" /></AdminGate>}

        {cmsPages?.[activeView] && !['home','properties','projects','commercial','plots','rentals','pgs','about','property-detail','project-detail','service-detail','services','offers','offer-detail','blogs','contact','legal','valuator','post-property','realtors','realtor-profile','knowledge-hub','buyers-guide','trends-news','broker-knowledge-hub','admin-hub','broker-hub','broker-login','register','signin','my-account','affiliate-login','affiliate-dashboard','affiliate-register','affiliate-landing'].includes(activeView) && (
          <CmsPageView pageId={activeView} />
        )}
        </Suspense>
      </main>

      {/* 19. Footer: Multi-column links, localities, company info, MahaRERA disclaimer, back to top */}
      <Footer onOpenIconModal={() => setIconModalOpen(true)} />

      {/* 18. Bottom Sticky Bar: Clean evenly spaced mobile navigation */}
      {activeView !== 'admin-hub' && <BottomStickyBar onOpenFeaturesMenu={() => setFeaturesMenuOpen(true)} />}


      {/* Global Overlays & Modals */}
      <ToastContainer />
      <SuperAdminPinModal />
      <IconSystemModal isOpen={iconModalOpen} onClose={() => setIconModalOpen(false)} />
      <FeaturesQuickMenuModal 
        isOpen={featuresMenuOpen} 
        onClose={() => setFeaturesMenuOpen(false)}
        onOpenEMIModal={() => setEmiModalOpen(true)}
        onOpenIconModal={() => setIconModalOpen(true)}
        onOpenAffiliateModal={() => setActiveView('affiliate-landing')}
        onOpenAdvertiseModal={() => setAdvertiseModalOpen(true)}
      />
      <EMICalculatorModal 
        isOpen={emiModalOpen} 
        onClose={() => setEmiModalOpen(false)} 
      />
      <AffiliateModal 
        isOpen={affiliateModalOpen} 
        onClose={() => setAffiliateModalOpen(false)} 
      />
      <AdvertiseModal 
        isOpen={advertiseModalOpen} 
        onClose={() => setAdvertiseModalOpen(false)} 
      />
    </div>
  );
};

export default function App() {
  return (
    <ThemeProvider>
      <AppProvider>
        <AppContent />
      </AppProvider>
    </ThemeProvider>
  );
}
