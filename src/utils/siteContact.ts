// The website's helpline and WhatsApp number, as set in
// Admin → Platform Master Settings → Contact. AppContext updates these on
// every render, so every call/WhatsApp button follows the admin setting.
const DEFAULT_PHONE = '+91 8010506030';
let phone = DEFAULT_PHONE;
let whatsapp = '';

const digits = (v: string) => v.replace(/[^0-9]/g, '');
const withCountry = (v: string) => {
  const d = digits(v);
  return d.length === 10 ? `91${d}` : d;
};

export function setSiteContact(supportPhone?: string, whatsappNumber?: string) {
  phone = supportPhone && digits(supportPhone).length >= 10 ? supportPhone.trim() : DEFAULT_PHONE;
  whatsapp = whatsappNumber && digits(whatsappNumber).length >= 10 ? whatsappNumber.trim() : '';
}

/** Helpline as shown to people, e.g. "+91 8010506030". */
export const sitePhone = () => phone;
/** For tel: links, e.g. "+918010506030". */
export const siteTel = () => `+${withCountry(phone)}`;
/** For wa.me links, e.g. "918010506030". */
export const siteWa = () => withCountry(whatsapp || phone);
