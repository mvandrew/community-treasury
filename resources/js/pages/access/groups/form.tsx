import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { actions } from '@/lib/interface-labels';
import { index, store, update } from '@/routes/access/groups';

type Sections = Record<string, { label: string; readOnly: boolean }>;

type Group = {
    id: number;
    name: string;
    system: boolean;
    members: { id: number; name: string }[];
    permissions: Record<string, number>;
};

function Members({ members }: { members: Group['members'] }) {
    return (
        <section className="space-y-2" aria-labelledby="group-members">
            <h2 id="group-members" className="font-semibold">
                Участники
            </h2>
            {members.length ? (
                <ul className="ml-5 list-disc">
                    {members.map((member) => (
                        <li key={member.id} className="break-words">
                            {member.name}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">Участников нет.</p>
            )}
        </section>
    );
}

function GroupEditor({
    group,
    sections,
}: {
    group: Group | null;
    sections: Sections;
}) {
    const form = useForm({
        name: group?.name ?? '',
        permissions: Object.fromEntries(
            Object.keys(sections).map((code) => [
                code,
                group?.permissions[code] ?? 0,
            ]),
        ),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (group) {
            form.submit(update(group.id), { preserveScroll: true });
        } else {
            form.submit(store());
        }
    }

    return (
        <form className="space-y-6" onSubmit={submit}>
            <div className="grid gap-2">
                <Label htmlFor="group-name">Название</Label>
                <Input
                    id="group-name"
                    name="name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    required
                    maxLength={150}
                    disabled={form.processing}
                    aria-invalid={Boolean(form.errors.name)}
                    aria-describedby={
                        form.errors.name ? 'group-name-error' : undefined
                    }
                />
                <InputError id="group-name-error" message={form.errors.name} />
            </div>

            <fieldset className="space-y-3" disabled={form.processing}>
                <legend className="font-semibold">Разделы</legend>
                <InputError message={form.errors.permissions} />
                <div className="divide-y border">
                    {Object.entries(sections).map(([code, section]) => {
                        const id = `permission-${code}`;
                        const current = form.data.permissions[code];
                        const error = form.errors[`permissions.${code}`];
                        const setLevel = (value: number) =>
                            form.setData('permissions', {
                                ...form.data.permissions,
                                [code]: value,
                            });

                        return (
                            <div
                                key={code}
                                className="grid gap-2 p-3 sm:grid-cols-[1fr_auto] sm:items-center"
                            >
                                <Label id={`${id}-label`} htmlFor={id}>
                                    {section.label}
                                </Label>
                                {section.readOnly ? (
                                    <div className="flex min-h-9 items-center gap-3">
                                        <Checkbox
                                            id={id}
                                            checked={current === 1}
                                            onCheckedChange={(checked) =>
                                                setLevel(checked ? 1 : 0)
                                            }
                                            aria-labelledby={`${id}-label`}
                                            aria-invalid={Boolean(error)}
                                            aria-describedby={
                                                error
                                                    ? `${id}-error`
                                                    : undefined
                                            }
                                        />
                                        <Label
                                            htmlFor={id}
                                            className="min-h-9 cursor-pointer text-sm font-normal"
                                        >
                                            Доступен
                                        </Label>
                                    </div>
                                ) : (
                                    <Select
                                        value={String(current)}
                                        onValueChange={(value) =>
                                            setLevel(Number(value))
                                        }
                                        disabled={form.processing}
                                    >
                                        <SelectTrigger
                                            id={id}
                                            aria-labelledby={`${id}-label`}
                                            aria-invalid={Boolean(error)}
                                            aria-describedby={
                                                error
                                                    ? `${id}-error`
                                                    : undefined
                                            }
                                            className="w-full sm:w-44"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="0">
                                                Нет доступа
                                            </SelectItem>
                                            <SelectItem value="1">
                                                Просмотр
                                            </SelectItem>
                                            <SelectItem value="2">
                                                Редактирование
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                )}
                                <InputError
                                    id={`${id}-error`}
                                    message={error}
                                    className="sm:col-span-2"
                                />
                            </div>
                        );
                    })}
                </div>
            </fieldset>

            {group && <Members members={group.members} />}

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={form.processing}>
                    {group ? actions.save : actions.createGroup}
                </Button>
                {form.recentlySuccessful && (
                    <p role="status" className="text-sm text-muted-foreground">
                        Изменения сохранены.
                    </p>
                )}
            </div>
        </form>
    );
}

export default function GroupForm({
    group,
    sections,
}: {
    group: Group | null;
    sections: Sections;
}) {
    const title = group?.name ?? 'Новая группа';

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-8">
            <Head title={title} />
            <Link
                href={index()}
                className="inline-block text-sm text-muted-foreground underline-offset-4 hover:underline"
            >
                Все группы
            </Link>
            <h1 className="text-2xl font-semibold break-words">{title}</h1>

            {group?.system ? (
                <>
                    <p className="text-muted-foreground">
                        Системная группа. Участники имеют доступ ко всем
                        разделам.
                    </p>
                    <Members members={group.members} />
                </>
            ) : (
                <GroupEditor
                    key={group?.id ?? 'new'}
                    group={group}
                    sections={sections}
                />
            )}
        </div>
    );
}
