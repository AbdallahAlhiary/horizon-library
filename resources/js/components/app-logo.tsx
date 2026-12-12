import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <AppLogoIcon className="size-8 shrink-0 dark:[&_rect]:fill-[#2a2f3b]" />
            <span className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate text-[0.95rem] font-semibold tracking-[-0.01em]">
                    Horizon Library
                </span>
            </span>
        </>
    );
}
