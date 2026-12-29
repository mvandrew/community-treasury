import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, LogOut, UserRound } from 'lucide-react';
import { useAdminNavigation } from '@/hooks/use-admin-navigation';
import { actions, pageTitles } from '@/lib/interface-labels';
import { home, logout } from '@/routes';
import { edit as profile } from '@/routes/profile';

const itemClass =
    'flex min-h-12 w-full items-center gap-3 rounded-lg px-3 py-2 text-left font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

export default function Dashboard() {
    const { name, auth } = usePage().props;
    const adminItems = useAdminNavigation();
    const items = [
        ...adminItems,
        { title: pageTitles.profile, href: profile(), icon: UserRound },
    ];

    return (
        <>
            <Head title={pageTitles.home} />
            <main className="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 sm:p-8">
                <h1 className="text-2xl font-semibold wrap-anywhere">{name}</h1>
                {!!auth.access?.sections.statement && (
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">Ведомость</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Ведомость появится здесь, когда раздел будет готов.
                        </p>
                    </section>
                )}
                <nav
                    aria-label={pageTitles.home}
                    className="divide-y rounded-xl border p-2"
                >
                    {items.map(({ title, href, icon: Icon }) => (
                        <Link className={itemClass} key={title} href={href}>
                            {Icon && (
                                <Icon aria-hidden className="size-5 shrink-0" />
                            )}
                            {title}
                            <ChevronRight
                                aria-hidden
                                className="ml-auto size-4 shrink-0"
                            />
                        </Link>
                    ))}
                    <Link
                        className={itemClass}
                        href={logout()}
                        as="button"
                        onClick={() => router.flushAll()}
                    >
                        <LogOut aria-hidden className="size-5" />
                        {actions.signOut}
                    </Link>
                </nav>
            </main>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: pageTitles.home, href: home() }],
};
