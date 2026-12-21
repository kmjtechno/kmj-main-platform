export interface SessionCookieFlagsProps {
    httpOnly: boolean;
    secure: boolean;
    sameSiteStrict: boolean;
}

export function SessionCookieFlagsCard({
    httpOnly,
    secure,
    sameSiteStrict,
}: SessionCookieFlagsProps) {
    const hardened = httpOnly && secure && sameSiteStrict;
    const status = hardened ? 'COOKIE_FLAGS_HARDENED' : 'COOKIE_FLAGS_WEAK';

    return (
        <section aria-label="Session Cookie Flags">
            <h3>Session Cookie Flags</h3>
            <p>Status: {status}</p>
            <p>HttpOnly: {String(httpOnly)}</p>
            <p>Secure: {String(secure)}</p>
        </section>
    );
}
