import { Form, Head, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actions, pageTitles } from '@/lib/interface-labels';
import { edit, update } from '@/routes/community';

type Props = {
    accountingDate: string;
    timezone: string;
};

export default function Community({ accountingDate, timezone }: Props) {
    const { name } = usePage().props;

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-8">
            <Head key={name} title={pageTitles.community} />
            <h1 className="text-2xl font-semibold">{pageTitles.community}</h1>
            <Form {...update.form()} className="space-y-6">
                {({ processing, errors, recentlySuccessful }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="community-name">
                                Название сообщества
                            </Label>
                            <Input
                                id="community-name"
                                name="community_name"
                                defaultValue={name}
                                maxLength={255}
                                required
                                aria-invalid={Boolean(errors.community_name)}
                                aria-describedby={
                                    errors.community_name
                                        ? 'community-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="community-error"
                                message={errors.community_name}
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button disabled={processing}>
                                {actions.save}
                            </Button>
                            {recentlySuccessful && (
                                <p
                                    className="text-sm text-muted-foreground"
                                    role="status"
                                >
                                    Название сохранено.
                                </p>
                            )}
                        </div>
                    </>
                )}
            </Form>
            <dl className="grid gap-1 border-t pt-4 text-sm">
                <dt className="text-muted-foreground">Дата учёта</dt>
                <dd>
                    {accountingDate} · {timezone}
                </dd>
            </dl>
        </div>
    );
}

Community.layout = {
    breadcrumbs: [{ title: pageTitles.community, href: edit() }],
};
