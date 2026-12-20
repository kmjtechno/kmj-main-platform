export interface KristiSpeechRecognitionResult {
    transcript: string;
}

interface SpeechRecognitionLike {
    lang: string;
    interimResults: boolean;
    maxAlternatives: number;
    onresult:
        | ((event: {
              results: ArrayLike<ArrayLike<{ transcript: string }>>;
          }) => void)
        | null;
    onerror: ((event: { error?: string }) => void) | null;
    onend: (() => void) | null;
    start: () => void;
    stop: () => void;
}

type SpeechRecognitionCtor = new () => SpeechRecognitionLike;

interface WindowWithSpeech extends Window {
    SpeechRecognition?: SpeechRecognitionCtor;
    webkitSpeechRecognition?: SpeechRecognitionCtor;
}

export function isKristiVoiceSupported(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const win = window as WindowWithSpeech;

    return Boolean(win.SpeechRecognition || win.webkitSpeechRecognition);
}

export function startKristiVoiceCapture(
    onTranscript: (result: KristiSpeechRecognitionResult) => void,
    onDone?: () => void,
    lang: string = 'en-IN',
): (() => void) | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const win = window as WindowWithSpeech;
    const Ctor = win.SpeechRecognition || win.webkitSpeechRecognition;
    if (!Ctor) {
        return null;
    }

    const recognition = new Ctor();
    recognition.lang = lang;
    recognition.interimResults = false;
    recognition.maxAlternatives = 1;

    recognition.onresult = (event) => {
        const first = event.results?.[0]?.[0]?.transcript?.trim();
        if (first) {
            onTranscript({ transcript: first });
        }
    };
    recognition.onerror = () => {
        onDone?.();
    };
    recognition.onend = () => {
        onDone?.();
    };

    try {
        recognition.start();
    } catch {
        onDone?.();
        return null;
    }

    return () => {
        try {
            recognition.stop();
        } catch {
            // Ignore stop errors when recognition already ended.
        }
    };
}
