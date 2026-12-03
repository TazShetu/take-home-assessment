export type SelectOption = {
    value: string;
    label: string;
};

/**
 * Money arrives from the server already formatted. `usd` is the exact
 * nine-decimal amount; `display` is rounded for reading. The browser never
 * does arithmetic on money.
 */
export type Money = {
    usd: string;
    display: string;
};

export type EstimateLine = {
    label: string;
    tokens: number;
    maxTokens: number;
    ratePerMillion: string;
};

export type PriceEstimate = {
    typical: Money;
    maximum: Money;
    providerCost: {
        typical: Money;
        maximum: Money;
    };
    markupPercent: number;
    lines: EstimateLine[];
};

export type EstimateRequest = {
    prompt: string;
    size: string;
    quality: string;
    reference_image_count: number;
};

export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type CostBreakdownLine = {
    label: string;
    tokens: number;
    ratePerMillion: string;
    cost: Money;
};

/** How a succeeded generation's price adds up. */
export type GenerationCostBreakdown = {
    lines: CostBreakdownLine[];
    providerCost: Money;
    markupPercent: number;
    markup: Money;
    price: Money;
};

export type GenerationListItem = {
    id: number;
    status: GenerationStatus;
    statusLabel: string;
    /** Succeeded or failed. The history page polls while any item is not. */
    isFinished: boolean;
    prompt: string;
    sizeLabel: string;
    qualityLabel: string;
    referenceImages: string[];
    estimatedPrice: Money;
    maxPrice: Money;
    /** What the user was charged: null until finished, zero when failed. */
    price: Money | null;
    failureMessage: string | null;
    /** Null when there is no image, or Pixelforge's link has expired. */
    imageUrl: string | null;
    imageExpired: boolean;
    createdAt: string | null;
    completedAt: string | null;
    costBreakdown: GenerationCostBreakdown | null;
};

/** A page of results from Laravel's paginate(). */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};
