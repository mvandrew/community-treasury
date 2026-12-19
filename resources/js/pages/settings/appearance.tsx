import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { pageTitles } from '@/lib/interface-labels';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title={pageTitles.appearance} />

            <h1 className="sr-only">{pageTitles.appearance}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={pageTitles.appearance}
                    description="Выберите тему интерфейса."
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: pageTitles.appearance,
            href: editAppearance(),
        },
    ],
};
