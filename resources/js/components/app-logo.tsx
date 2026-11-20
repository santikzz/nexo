import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex size-8 shrink-0">
                <AppLogoIcon className="size-8 fill-current text-white dark:text-black" />
            </div>
            <span className="truncate font-title text-base leading-tight font-semibold group-data-[collapsible=icon]:hidden">
                Nexo
            </span>
        </>
    );
}
