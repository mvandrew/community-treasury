import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actions, pageTitles } from '@/lib/interface-labels';
import { index, update } from '@/routes/access/users';
import type { Account } from './index';

type Props = {
    account: Account;
    groups: { id: number; name: string }[];
    selected: number[];
};

export default function UserForm({ account, groups, selected }: Props) {
    const form = useForm({
        name: account.name,
        is_enabled: account.is_enabled,
        groups: selected,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(account.id), { preserveScroll: true });
    }

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-8">
            <Head title={account.name} />
            <Link
                href={index()}
                className="inline-block text-sm text-muted-foreground underline-offset-4 hover:underline"
            >
                {pageTitles.users}
            </Link>
            <div className="space-y-1">
                <h1 className="text-2xl font-semibold wrap-anywhere">
                    {account.name}
                </h1>
                <p className="wrap-anywhere text-muted-foreground">
                    {account.email}
                </p>
            </div>
            <form className="space-y-6" onSubmit={submit}>
                <div className="grid gap-2">
                    <Label htmlFor="user-name">Имя</Label>
                    <Input
                        id="user-name"
                        name="name"
                        required
                        maxLength={255}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        disabled={form.processing}
                        aria-invalid={Boolean(form.errors.name)}
                        aria-describedby={
                            form.errors.name ? 'user-name-error' : undefined
                        }
                    />
                    <InputError
                        id="user-name-error"
                        message={form.errors.name}
                    />
                </div>
                <div>
                    <Label className="min-h-11 cursor-pointer">
                        <Checkbox
                            checked={form.data.is_enabled}
                            disabled={form.processing}
                            onCheckedChange={(checked) =>
                                form.setData('is_enabled', checked)
                            }
                        />
                        Учётная запись активна
                    </Label>
                    {!form.data.is_enabled && account.is_enabled && (
                        <p className="text-sm text-muted-foreground">
                            После сохранения все сеансы пользователя завершатся.
                        </p>
                    )}
                </div>
                <fieldset disabled={form.processing}>
                    <legend className="mb-2 font-semibold">
                        {pageTitles.userGroups}
                    </legend>
                    {groups.map((group) => (
                        <Label
                            key={group.id}
                            className="min-h-11 cursor-pointer"
                        >
                            <Checkbox
                                checked={form.data.groups.includes(group.id)}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'groups',
                                        checked
                                            ? [...form.data.groups, group.id]
                                            : form.data.groups.filter(
                                                  (id) => id !== group.id,
                                              ),
                                    )
                                }
                            />
                            <span className="min-w-0 wrap-anywhere">
                                {group.name}
                            </span>
                        </Label>
                    ))}
                    <div role="alert">
                        <InputError message={form.errors.groups} />
                    </div>
                </fieldset>
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {actions.save}
                    </Button>
                    {form.recentlySuccessful && !form.isDirty && (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            Изменения сохранены.
                        </p>
                    )}
                </div>
            </form>
        </div>
    );
}
