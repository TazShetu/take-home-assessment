import type { Money } from './generations';

/** Succeeded generations and their money for a day, a user or the range. */
export type UsageAmounts = {
    generations: number;
    spend: Money;
    providerCost: Money;
    profit: Money;
};

/**
 * Pixelforge's own bill for the same period. `difference` is Pixelforge's
 * cost minus ours, so it can be negative (for example "-0.000000001").
 */
export type PixelforgeComparison = {
    generations: number;
    cost: Money;
    matches: boolean;
    difference: Money;
};

export type UsageReportUser = {
    /** Null once the user deleted their account; their charges stay. */
    userId: number | null;
    name: string;
    email: string | null;
    amounts: UsageAmounts;
};

export type UsageReportDay = {
    /** YYYY-MM-DD, in UTC. */
    date: string;
    totals: UsageAmounts;
    users: UsageReportUser[];
    pixelforge: PixelforgeComparison | null;
};

export type UsageReport = {
    startDate: string;
    endDate: string;
    /** Newest first. */
    days: UsageReportDay[];
    totals: UsageAmounts;
    pixelforgeTotal: PixelforgeComparison | null;
    pixelforgeAvailable: boolean;
};
