import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { actions, pageTitles } from '@/lib/interface-labels';
import { create, edit } from '@/routes/access/groups';

type GroupSummary = {
    id: number;
    name: string;
    system: boolean;
    memberCount: number;
};

export default function GroupIndex({ groups }: { groups: GroupSummary[] }) {
    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-8">
            <Head title={pageTitles.userGroups} />

            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold">
                    {pageTitles.userGroups}
                </h1>
                <Button asChild>
                    <Link href={create()}>{actions.createGroup}</Link>
                </Button>
            </div>

            {groups.length === 0 ? (
                <p className="text-muted-foreground">Групп пока нет.</p>
            ) : (
                <ul className="divide-y border">
                    {groups.map((group) => (
                        <li key={group.id}>
                            <Link
                                href={edit(group.id)}
                                className="flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 hover:bg-muted focus-visible:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                            >
                                <span className="flex min-w-0 flex-wrap items-center gap-2">
                                    <span className="min-w-0 font-medium break-words">
                                        {group.name}
                                    </span>
                                    {group.system && (
                                        <Badge variant="secondary">
                                            Системная
                                        </Badge>
                                    )}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Участников: {group.memberCount}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
