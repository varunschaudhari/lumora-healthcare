import AppLogoIcon from '@/components/app-logo-icon';
import type { AuthLayoutProps } from '@/types';

/**
 * Sign-in pages: the Lumora brand panel beside a white card.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-wrap bg-background">
            <section className="flex flex-[1_1_420px] flex-col justify-center gap-8 bg-[#0C3B3D] px-8 py-12 text-[#D3E4E1] md:px-16">
                <div className="flex items-center gap-3">
                    <AppLogoIcon className="size-12" />
                    <div className="leading-tight">
                        <p className="text-xl font-extrabold text-white">
                            Lumora
                        </p>
                        <p className="text-xs font-bold tracking-[0.12em] text-[#F7C97E] uppercase">
                            Insurance Verification
                        </p>
                    </div>
                </div>
                <div className="max-w-md">
                    <p className="text-3xl leading-tight font-extrabold tracking-tight text-white">
                        One place for every dental insurance verification.
                    </p>
                    <p className="mt-3 text-[15px] leading-relaxed text-[#A9C2BE]">
                        For Lumora Healthcare staff only. Records are separated
                        by practice, and each employee sees only the practices
                        assigned to them.
                    </p>
                </div>
            </section>

            <main className="flex flex-[1_1_480px] items-center justify-center px-6 py-12">
                <div className="w-full max-w-md rounded-2xl border border-border bg-card p-8 shadow-sm">
                    {(title || description) && (
                        <div className="mb-6">
                            {title && (
                                <h1 className="text-2xl font-extrabold tracking-tight">
                                    {title}
                                </h1>
                            )}
                            {description && (
                                <p className="mt-1.5 text-sm text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                    )}
                    {children}
                    <p className="mt-6 border-t border-border pt-4 text-xs leading-relaxed text-muted-foreground">
                        This system holds protected health information.
                        Unauthorized access is prohibited and all activity is
                        logged.
                    </p>
                </div>
            </main>
        </div>
    );
}
