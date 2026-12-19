import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { actions, pageTitles } from '@/lib/interface-labels';
import { login } from '@/routes';
import { edit } from '@/routes/profile';

export default function Welcome() {
    const { auth, name } = usePage().props;

    return (
        <main className="mx-auto flex min-h-svh max-w-lg flex-col justify-center gap-6 p-6">
            <Head title={pageTitles.home} />
            <h1 className="text-2xl font-semibold">{name}</h1>
            <div>
                <Button asChild>
                    <Link href={auth.user ? edit() : login()}>
                        {auth.user ? pageTitles.profile : actions.signIn}
                    </Link>
                </Button>
            </div>
        </main>
    );
}
