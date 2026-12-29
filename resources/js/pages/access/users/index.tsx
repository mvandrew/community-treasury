import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { pageTitles } from '@/lib/interface-labels';
import { create, edit } from '@/routes/access/users';

export type Account = {
    id: number;
    name: string;
    email: string;
    is_enabled: boolean;
};

export default function UserIndex({ users }: { users: Account[] }) {
    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-8">
            <Head title={pageTitles.users} />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">{pageTitles.users}</h1>
                <Button asChild>
                    <Link href={create()}>Создать пользователя</Link>
                </Button>
            </div>
            <ul className="divide-y border">
                {users.map((user) => (
                    <li key={user.id}>
                        <Link
                            href={edit(user.id)}
                            className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-muted focus-visible:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                        >
                            <span className="min-w-0">
                                <span className="block font-medium wrap-anywhere">
                                    {user.name}
                                </span>
                                <span className="block text-sm wrap-anywhere text-muted-foreground">
                                    {user.email}
                                </span>
                            </span>
                            <Badge
                                variant={
                                    user.is_enabled ? 'secondary' : 'outline'
                                }
                            >
                                {user.is_enabled ? 'Активен' : 'Отключён'}
                            </Badge>
                        </Link>
                    </li>
                ))}
            </ul>
        </div>
    );
}
