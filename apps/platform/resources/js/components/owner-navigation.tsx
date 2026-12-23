import { Link } from '@inertiajs/react';
import { ArrowUpRight, ChevronRight } from 'lucide-react';
import { useEffect, type ReactNode, type RefObject } from 'react';

export function OwnerGroup({
    title,
    expanded,
    children,
}: {
    title: string;
    expanded: boolean;
    children: ReactNode;
}) {
    return (
        <details className="owner-group" open={expanded}>
            <summary>
                {title}
                <ChevronRight aria-hidden="true" size={15} />
            </summary>
            <nav aria-label={title}>{children}</nav>
        </details>
    );
}
export function OwnerResults({
    items,
    total,
    close,
}: {
    items: { label: string; category: string; href: string }[];
    total: number;
    close: () => void;
}) {
    return (
        <>
            <p role="status">
                {!total
                    ? 'No matches. Try a shorter name.'
                    : total > items.length
                      ? 'Showing the first ' +
                        items.length +
                        ' of ' +
                        total +
                        '. Refine your search.'
                      : total + ' results'}
            </p>
            <nav aria-label="Search results">
                {items.map(({ label, href, category }) => {
                    const Item = href.startsWith('#') ? 'a' : Link;
                    return (
                        <Item key={category + href} href={href} onClick={close}>
                            <span>{label}</span>
                            <small>{category}</small>
                            <ArrowUpRight size={16} aria-hidden="true" />
                        </Item>
                    );
                })}
            </nav>
        </>
    );
}

export function useOwnerDrawer(
    open: boolean,
    setOpen: (value: boolean) => void,
    trigger: RefObject<HTMLButtonElement | null>,
) {
    useEffect(() => {
        if (!open) return;
        const drawer = document.getElementById('owner-module-navigation');
        drawer?.querySelector('a')?.focus();
        function dismiss(event: Event) {
            if (
                event.target instanceof Node &&
                !drawer?.contains(event.target) &&
                !trigger.current?.contains(event.target)
            )
                setOpen(false);
        }
        const mobile = window.matchMedia('(max-width: 700px)');
        const resize = () => setOpen(false);
        mobile.addEventListener('change', resize);
        document.addEventListener('pointerdown', dismiss);
        document.addEventListener('focusin', dismiss);

        return () => {
            mobile.removeEventListener('change', resize);
            document.removeEventListener('pointerdown', dismiss);
            document.removeEventListener('focusin', dismiss);
        };
    }, [open, setOpen, trigger]);
}
