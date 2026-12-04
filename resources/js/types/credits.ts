import type { Money } from './generations';

/** A fake "Buy credits" pack, in whole dollars. */
export type CreditPack = {
    usd: number;
    label: string;
};

/** Shared with every page for signed-in users. */
export type Credits = {
    balance: Money;
    /** The balance minus the maximum price of unfinished generations. */
    available: Money;
    packs: CreditPack[];
};
