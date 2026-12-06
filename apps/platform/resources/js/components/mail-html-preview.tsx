import { useEffect, useState } from 'react';

type Props = {
    base: string;
    mode: 'catalog' | 'compose';
    kind?: string;
    subject?: string;
    body?: string;
};

type Preview = { html: string; text: string };

// Only the server's escaped, first-party Blade output is rendered. The sandbox
// prevents scripts, forms, popups and access to the parent document. Brand
// artwork is loaded from this deployment, never from a tracking pixel.
function isolatedHtml(html: string): string {
    const csp =
        "default-src 'none'; img-src " +
        window.location.origin +
        "/assets/brand/; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'";
    return html
        .replaceAll(
            'src="https://kmjtechno.com/assets/brand/',
            'src="/assets/brand/',
        )
        .replace(/(<a\b[^>]*?)\s+href="[^"]*"/gi, '$1')
        .replace(
            '<head>',
            '<head><meta http-equiv="Content-Security-Policy" content="' +
                csp +
                '">',
        );
}

export default function MailHtmlPreview({
    base,
    mode,
    kind,
    subject,
    body,
}: Props) {
    const [preview, setPreview] = useState<Preview | null>(null);
    const [failed, setFailed] = useState(false);
    const [format, setFormat] = useState<'html' | 'text'>('html');

    useEffect(() => {
        const controller = new AbortController();
        const render = async () => {
            try {
                const xsrf = document.cookie
                    .split('; ')
                    .find((value) => value.startsWith('XSRF-TOKEN='))
                    ?.slice('XSRF-TOKEN='.length);
                const response = await fetch(base + '/templates/render', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: controller.signal,
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        ...(xsrf
                            ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) }
                            : {}),
                    },
                    body: JSON.stringify(
                        mode === 'catalog'
                            ? { mode, kind }
                            : { mode, subject, body },
                    ),
                });
                if (!response.ok) throw new Error('Preview unavailable');
                const data: unknown = await response.json();
                if (
                    !data ||
                    typeof data !== 'object' ||
                    !('html' in data) ||
                    !('text' in data) ||
                    typeof data.html !== 'string' ||
                    typeof data.text !== 'string' ||
                    !data.html.trimStart().startsWith('<!doctype html>')
                ) {
                    throw new Error('Invalid preview');
                }
                if (!controller.signal.aborted) {
                    const result = data as Preview;
                    setPreview({
                        html: isolatedHtml(result.html),
                        text: result.text,
                    });
                }
            } catch {
                if (!controller.signal.aborted) setFailed(true);
            }
        };
        void render();
        return () => controller.abort();
    }, [base, mode, kind, subject, body]);

    return (
        <div
            className="kmj-mail-html-preview min-w-0"
            aria-label="Branded email preview"
        >
            <div className="kmj-mail-preview-tools">
                <div>
                    <strong>Recipient view</strong>
                    <small>Actual KMJ email template · Preview only</small>
                </div>
                <div role="group" aria-label="Preview format">
                    <button
                        type="button"
                        aria-pressed={format === 'html'}
                        onClick={() => setFormat('html')}
                    >
                        HTML
                    </button>
                    <button
                        type="button"
                        aria-pressed={format === 'text'}
                        onClick={() => setFormat('text')}
                    >
                        Plain text
                    </button>
                </div>
            </div>
            {failed ? (
                <p role="alert" className="p-4 text-sm">
                    Preview unavailable. No message was sent.
                </p>
            ) : !preview ? (
                <p role="status" className="p-4 text-sm">
                    Rendering branded email…
                </p>
            ) : format === 'html' ? (
                <iframe
                    title="KMJ branded HTML email preview"
                    sandbox=""
                    referrerPolicy="no-referrer"
                    srcDoc={preview.html}
                    className="kmj-mail-preview-frame"
                />
            ) : (
                <pre className="kmj-mail-preview-text">{preview.text}</pre>
            )}
        </div>
    );
}
