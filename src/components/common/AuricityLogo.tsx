import React from 'react';

interface AuricityLogoProps {
  variant?: 'icon' | 'compact' | 'full' | 'watermark';
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl' | 'hero';
  className?: string;
  theme?: 'light' | 'dark';
  onClick?: () => void;
}

const markSizes: Record<string, string> = {
  xs: 'w-7 h-7', sm: 'w-9 h-9', md: 'w-12 h-12', lg: 'w-16 h-16', xl: 'w-20 h-20', hero: 'w-28 h-28'
};

export const AuricityLogoMark: React.FC<{ className?: string; size?: number | string }> = ({ className = 'w-10 h-10', size }) => (
  <img loading="lazy" decoding="async" src="/auricity-logo-mark.png" alt="Auricity" className={className} style={size ? { width: size, height: size } : undefined} />
);

export const AuricityLogo: React.FC<AuricityLogoProps> = ({ variant = 'compact', size = 'md', className = '', onClick }) => {
  if (variant === 'icon') {
    return <img loading="lazy" decoding="async" onClick={onClick} src="/auricity-logo-mark.png" alt="Auricity" className={`${markSizes[size] || markSizes.md} object-contain select-none ${onClick ? 'cursor-pointer' : ''} ${className}`} />;
  }

  if (variant === 'watermark') {
    return <img loading="lazy" decoding="async" src="/auricity-brand-logo.png" alt="" aria-hidden="true" className={`pointer-events-none select-none object-contain opacity-10 ${className}`} />;
  }

  return (
    <img loading="lazy" decoding="async"
      onClick={onClick}
      src="/auricity-brand-logo.png"
      alt="Auricity — 0% Brokerage | 100% Trust"
      className={`object-contain object-left select-none ${onClick ? 'cursor-pointer' : ''} ${className}`}
    />
  );
};
