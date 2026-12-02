export type RuntimeMode = 'vps' | 'shared';
export type LiveTransport = 'reverb' | 'polling';

export interface RuntimeInfo {
    mode: RuntimeMode;
    live: {
        transport: LiveTransport;
        poll_seconds: number;
    };
}
