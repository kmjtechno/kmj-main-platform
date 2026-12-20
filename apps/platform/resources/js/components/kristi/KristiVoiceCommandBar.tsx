import { useState, type FormEvent } from 'react';
import {
    parseKristiCommand,
    type ParsedKristiIntent,
} from '@/lib/kristi-command-parser';

type KristiVoiceCommandBarProps = {
    onDispatchCapability: (capability: string, label: string) => void;
    disabled?: boolean;
};

export function KristiVoiceCommandBar({
    onDispatchCapability,
    disabled = false,
}: KristiVoiceCommandBarProps) {
    const [query, setQuery] = useState('');
    const [lastIntent, setLastIntent] = useState<ParsedKristiIntent | null>(
        null,
    );

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const parsed = parseKristiCommand(query);
        setLastIntent(parsed);
        if (parsed.matched && parsed.capability) {
            onDispatchCapability(parsed.capability, parsed.label);
            setQuery('');
        }
    }

    return (
        <section
            aria-label="Kristi Hinglish and English command bar"
            className="rounded-2xl border border-slate-800 bg-slate-950/90 p-3.5 text-slate-100 shadow-lg"
        >
            <form onSubmit={handleSubmit} className="flex items-center gap-2">
                <label htmlFor="kristi-command-input" className="sr-only">
                    Type a Hinglish or English command for Kristi
                </label>
                <input
                    id="kristi-command-input"
                    type="text"
                    value={query}
                    disabled={disabled}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Bolo ya likho: fleet dikhao, revenue batao..."
                    className="min-w-0 flex-1 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white placeholder:text-slate-500 focus:border-cyan-400 focus:outline-none"
                />
                <button
                    type="submit"
                    disabled={disabled || query.trim().length === 0}
                    className="shrink-0 rounded-xl bg-cyan-500 px-3.5 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400 disabled:opacity-50"
                >
                    Send
                </button>
            </form>

            {lastIntent ? (
                <p className="mt-2 text-[11px] text-slate-400">
                    {lastIntent.matched
                        ? `Matched (${lastIntent.language}): ${lastIntent.label}`
                        : lastIntent.label}
                </p>
            ) : null}
        </section>
    );
}
