export interface ProviderAccount {
    id: number;
    ulid: string;
    provider: 'digitalocean' | 'hetzner' | 'vultr' | 'aws';
    provider_label: string;
    name: string;
    is_valid: boolean;
    validated_at: string | null;
    /** Why the credentials were last refused, if they were. */
    validation_error: string | null;
    servers_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Provider {
    value: string;
    label: string;
}
