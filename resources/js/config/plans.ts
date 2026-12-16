import type { PlanKey } from '@/types';

export type Currency = 'usd' | 'ngn';

/** Monthly price in each currency, with the yearly figure as a per-month rate. */
export type PlanPrice = { monthly: number; yearly: number };

export interface PlanDetails {
    key: PlanKey;
    name: string;
    description: string;
    prices: Record<Currency, PlanPrice>;
    highlights: string[];
}

/**
 * Every plan, cheapest first, as the pricing page and the billing settings
 * show it. The limits each plan enforces live in App\Enums\Plan.
 */
export const plans: PlanDetails[] = [
    {
        key: 'hobby',
        name: 'Hobby',
        description: 'For side projects and trying flitops on a real server.',
        prices: {
            usd: { monthly: 2, yearly: 1.6 },
            ngn: { monthly: 2000, yearly: 1600 },
        },
        highlights: [
            '1 server',
            'Unlimited apps and deployments',
            "Let's Encrypt SSL",
            'Browser terminal',
            'Community support',
        ],
    },
    {
        key: 'pro',
        name: 'Pro',
        description: 'For developers and freelancers running production apps.',
        prices: {
            usd: { monthly: 5, yearly: 4 },
            ngn: { monthly: 5000, yearly: 4000 },
        },
        highlights: [
            'Unlimited servers',
            'Scheduled database backups',
            'Uptime monitoring',
            'Email support',
        ],
    },
    {
        key: 'team',
        name: 'Team',
        description: 'For agencies and teams sharing a fleet.',
        prices: {
            usd: { monthly: 15, yearly: 12 },
            ngn: { monthly: 15000, yearly: 12000 },
        },
        highlights: [
            'Everything in Pro',
            'Unlimited team members',
            'Owner, admin, developer, and viewer roles',
            'Multiple teams for clients',
            'Priority support',
        ],
    },
];

/** How long a new account can use flitops before choosing a plan. */
export const trialDays = 30;

/**
 * The trial and what follows it, in one line, so visitors know before they
 * sign up that flitops is paid after the trial.
 */
export function trialNote(currency: Currency): string {
    return `${trialDays}-day free trial, no card required. Then from ${formatPrice(plans[0].prices[currency].monthly, currency)} a month.`;
}

export function formatPrice(amount: number, currency: Currency): string {
    return new Intl.NumberFormat(currency === 'ngn' ? 'en-NG' : 'en-US', {
        style: 'currency',
        currency: currency.toUpperCase(),
        minimumFractionDigits: Number.isInteger(amount) ? 0 : 2,
        maximumFractionDigits: 2,
    }).format(amount);
}
