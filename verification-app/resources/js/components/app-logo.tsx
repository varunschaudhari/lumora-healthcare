import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    return (
        <>
            {/* Wrapped so the sidebar's 16px icon rule doesn't shrink the logo. */}
            <span className="flex size-9 shrink-0">
                <AppLogoIcon className="size-9" />
            </span>
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate text-base font-extrabold text-white">
                    Lumora
                </span>
                <span className="truncate text-[11px] font-bold tracking-[0.12em] text-[#F7C97E] uppercase">
                    Verification
                </span>
            </div>
        </>
    );
}
