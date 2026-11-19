/** Money as sent by the server. Never do arithmetic on `display`; `nano` is exact. */
export type Money = {
    nano: number;
    usd: string;
    display: string;
};

export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type Generation = {
    id: string;
    provider_id: string | null;
    status: GenerationStatus;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimate: { min: Money; max: Money };
    charge: Money | null;
    image_url: string | null;
    image_expired: boolean;
    image_url_expires_at: string | null;
    error_code: string | null;
    error_message: string | null;
    submit_attempts: number;
    created_at: string;
    started_at: string | null;
    completed_at: string | null;
};

export type TokenType =
    | 'input_text_tokens'
    | 'input_image_tokens'
    | 'output_tokens'
    | 'reasoning_tokens';

export type Estimate = {
    lines: {
        type: TokenType;
        min_tokens: number;
        max_tokens: number;
        rate: string;
    }[];
    min_charge: Money;
    max_charge: Money;
    min_cost: Money;
    max_cost: Money;
    markup_percent: number;
    affordable: boolean;
};

export type Breakdown = {
    lines: { type: TokenType; tokens: number; rate: string; cost: string }[];
    provider_cost: string;
    markup_percent: number;
    charge: string;
};

export type Credits = { balance: Money; available: Money };

export type Paginated<T> = {
    data: T[];
    links?: unknown;
    meta?: { current_page: number; last_page: number; total: number };
    current_page?: number;
    last_page?: number;
    prev_page_url?: string | null;
    next_page_url?: string | null;
};
