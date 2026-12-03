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

export type GenerationListItem = {
    id: number;
    prompt: string;
    status: GenerationStatus;
    statusLabel: string;
    sizeLabel: string;
    qualityLabel: string;
    estimatedPrice: string;
    maxPrice: string;
    price: string | null;
    errorMessage: string | null;
    createdAt: string | null;
};
