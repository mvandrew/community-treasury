import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { pageTitles } from '@/lib/interface-labels';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <div className="w-full max-w-sm min-w-0">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        {usePage().component !== 'auth/change-password' && (
                            <Link
                                href={home()}
                                className="flex flex-col items-center gap-2 font-medium"
                            >
                                <div className="mb-1 flex h-9 w-9 items-center justify-center rounded-md">
                                    <AppLogoIcon className="size-9" />
                                </div>
                                <span className="sr-only">
                                    {pageTitles.home}
                                </span>
                            </Link>
                        )}

                        <div className="space-y-2 text-center">
                            <h1 className="font-heading text-2xl font-semibold">
                                {title}
                            </h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
