/**
 * Installable-app support: registers the service worker, tells the page when a new version is
 * waiting, and keeps the browser's install prompt so a menu item can show it later.
 * State lives in one small store so React components can subscribe with useSyncExternalStore.
 */

type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

export type PwaState = {
    /** A newer version is installed and waiting for the user to reload. */
    updateReady: boolean;
    /** The browser offered to install the app (Chrome, Edge, Android). */
    canInstall: boolean;
    /** Already running as an installed app. */
    installed: boolean;
};

let state: PwaState = { updateReady: false, canInstall: false, installed: false };
let deferredPrompt: BeforeInstallPromptEvent | null = null;
let waitingWorker: ServiceWorker | null = null;
let started = false;
let workerLocale: string | null = null;
let registerWorker: ((locale: string) => void) | null = null;
/** Set while re-registering only for a language change: that worker takes over without asking. */
let silentSwitch = false;
let reloading = false;
const listeners = new Set<() => void>();

function set(patch: Partial<PwaState>): void {
    state = { ...state, ...patch };
    listeners.forEach((l) => l());
}

export function subscribe(listener: () => void): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

export function getState(): PwaState {
    return state;
}

/** True when the page runs as an installed app (home screen / desktop window). */
export function isStandalone(win: Window = window): boolean {
    const nav = win.navigator as Navigator & { standalone?: boolean };
    return (
        win.matchMedia?.('(display-mode: standalone)').matches === true || nav.standalone === true
    );
}

/** iPhone/iPad Safari never fires the install prompt; people add it from the Share menu instead. */
export function isIosSafari(userAgent: string): boolean {
    const ios =
        /iPad|iPhone|iPod/.test(userAgent) ||
        (/Macintosh/.test(userAgent) && /Mobile\//.test(userAgent));
    return ios && /Safari/.test(userAgent) && !/CriOS|FxiOS|EdgiOS/.test(userAgent);
}

function watchWaiting(registration: ServiceWorkerRegistration): void {
    const offer = (worker: ServiceWorker | null) => {
        // Only an update: on the very first install there is no old version to replace.
        if (worker && navigator.serviceWorker.controller) {
            if (silentSwitch) {
                silentSwitch = false;
                worker.postMessage({ type: 'SKIP_WAITING' });
                return;
            }
            waitingWorker = worker;
            set({ updateReady: true });
        }
    };
    offer(registration.waiting);
    registration.addEventListener('updatefound', () => {
        const installing = registration.installing;
        installing?.addEventListener('statechange', () => {
            if (installing.state === 'installed') offer(installing);
        });
    });
}

/** Switch to the waiting version and reload once it has taken over. */
export function applyUpdate(): void {
    if (!waitingWorker) {
        window.location.reload();
        return;
    }
    waitingWorker.postMessage({ type: 'SKIP_WAITING' });
}

/** Show the browser's install dialog; returns whether the user accepted. */
export async function promptInstall(): Promise<boolean> {
    if (!deferredPrompt) return false;
    const prompt = deferredPrompt;
    deferredPrompt = null;
    set({ canInstall: false });
    await prompt.prompt();
    const { outcome } = await prompt.userChoice;
    return outcome === 'accepted';
}

/**
 * Call once at start-up. Install-prompt listeners are attached straight away (the event can fire
 * before React mounts); the worker registers after the page has loaded so it never slows it down.
 */
export function startPwa(options: {
    enabled: boolean;
    updateMinutes: number;
    locale: string;
}): void {
    if (started || typeof window === 'undefined') return;
    started = true;
    set({ installed: isStandalone() });

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event as BeforeInstallPromptEvent;
        set({ canInstall: true });
    });
    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        set({ canInstall: false, installed: true });
    });

    if (!('serviceWorker' in navigator)) return;
    if (!options.enabled) {
        // Turned off in settings: remove a worker left from before.
        void navigator.serviceWorker
            .getRegistrations()
            .then((regs) => regs.forEach((r) => void r.unregister()));
        return;
    }
    if (!import.meta.env.PROD) return;

    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (reloading || !waitingWorker) return;
        reloading = true;
        window.location.reload();
    });

    registerWorker = (locale: string) => {
        workerLocale = locale;
        navigator.serviceWorker
            .register(`/sw.js?lang=${encodeURIComponent(locale)}`, {
                scope: '/',
                updateViaCache: 'none',
            })
            .then((registration) => {
                if (watched) return;
                watched = true;
                watchWaiting(registration);
                const minutes = Math.max(5, options.updateMinutes);
                window.setInterval(
                    () => void registration.update().catch(() => undefined),
                    minutes * 60_000,
                );
                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible')
                        void registration.update().catch(() => undefined);
                });
            })
            .catch(() => undefined);
    };
    let watched = false;
    const register = () => registerWorker?.(workerLocale ?? options.locale);
    if (document.readyState === 'complete') register();
    else window.addEventListener('load', register, { once: true });
}

/**
 * Keeps the worker's offline page in the user's language: the first page may be the sign-in screen,
 * before the workspace language is known, so this runs on every visit and re-registers on a change.
 */
export function syncPwaLocale(locale: string): void {
    if (!registerWorker || workerLocale === null || workerLocale === locale) return;
    silentSwitch = true;
    registerWorker(locale);
}
