import { Link } from '@inertiajs/react';

import Icon, { type IconName } from './Icon';

/** The page's main action, floating above the bottom navigation on phones and tablets. */
export default function Fab({ href, label, icon = 'plus' }: { href: string; label: string; icon?: IconName }) {
    return (
        <Link
            href={href}
            aria-label={label}
            title={label}
            className="fixed right-4 bottom-[calc(5.25rem+env(safe-area-inset-bottom))] z-20 flex size-14 items-center justify-center rounded-full bg-gradient-to-br from-cyan-500 to-cyan-700 text-white shadow-lg shadow-cyan-900/30 transition active:scale-90 md:bottom-5 lg:hidden print:hidden"
        >
            <Icon name={icon} className="size-6" />
        </Link>
    );
}
