import type { GenerationStatus, TokenType } from '@/types';

export const statusLabels: Record<GenerationStatus, string> = {
    pending: 'Submitting',
    queued: 'Queued',
    processing: 'Processing',
    succeeded: 'Succeeded',
    failed: 'Failed',
};

export const tokenLabels: Record<TokenType, string> = {
    input_text_tokens: 'Prompt text',
    input_image_tokens: 'Reference images',
    output_tokens: 'Output image',
    reasoning_tokens: 'Reasoning',
};

export function isActive(status: GenerationStatus): boolean {
    return (
        status === 'pending' || status === 'queued' || status === 'processing'
    );
}

/** Explains why a pending generation hasn't been accepted yet. */
export function retryReason(code: string | null): string | null {
    switch (code) {
        case 'rate_limit_exceeded':
            return 'Pixelforge rate limit hit, retrying shortly';
        case 'concurrency_limit_exceeded':
            return 'Waiting for a free generation slot';
        case 'overloaded':
            return 'Pixelforge is busy, retrying';
        case 'connection_error':
        case 'server_error':
            return 'Could not reach Pixelforge, retrying';
        default:
            return null;
    }
}

export function formatTokens(n: number): string {
    return n.toLocaleString();
}

export function formatDate(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
