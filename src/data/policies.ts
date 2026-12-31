// The owner's policies as sent on 29 Dec 2026. The text lives in
// api/content/policies.json so that the server can show the same words to
// readers without JavaScript. Admin → Pages Content → Legal can replace it.
import data from '../../api/content/policies.json';

export type PolicyKey = 'privacy' | 'terms' | 'refund';
export interface Policy { path: string; title: string; subtitle: string; effectiveDate: string; body: string }
export const POLICIES = data as Record<PolicyKey, Policy>;
export const POLICY_KEYS: PolicyKey[] = ['privacy', 'terms', 'refund'];
export const isPolicyKey = (k: string): k is PolicyKey => (POLICY_KEYS as string[]).includes(k);
/** View name of each policy page is its address without the slash. */
export const policyView = (k: PolicyKey) => POLICIES[k].path.slice(1);
export const policyOfView = (view: string): PolicyKey | undefined => POLICY_KEYS.find(k => policyView(k) === view);
