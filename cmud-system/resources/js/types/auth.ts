export type User = {
    id: number;
    name: string;
    full_name?: string | null;
    username?: string | null;
    designation?: string | null;
    branch?: { id: number; name: string; code: string | null } | null;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    is_super_admin?: boolean;
    is_active?: boolean;
    
    two_factor_enabled?: boolean;
    
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    page_access: string[];
    permission_keys: string[];
};


export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};



export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};

