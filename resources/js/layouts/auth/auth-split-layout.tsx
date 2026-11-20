import AppLogoIcon from '@/components/app-logo-icon';
import PixelBlast from '@/components/thirdparty/pixel-blast';
import { home } from '@/routes';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';

interface AuthLayoutProps {
    title?: string;
    description?: string;
}

export default function AuthSplitLayout({
    children,
    title,
    description,
}: PropsWithChildren<AuthLayoutProps>) {
    const { name } = usePage<SharedData>().props;

    return (
        <div className="grid min-h-svh lg:grid-cols-2">

            {/* brand panel - hidden on mobile. swap the gradient for a real <img> when an asset is available */}
            <div className="relative hidden flex-col justify-between overflow-hidden bg-neutral-900 p-10 text-white lg:flex">

                <div className="absolute inset-0" >
                    <PixelBlast
                        variant="square"
                        pixelSize={4}
                        color="#6bd2b5"
                        patternScale={2.5}
                        patternDensity={1.25}
                        pixelSizeJitter={0}
                        enableRipples
                        rippleSpeed={0.4}
                        rippleThickness={0.12}
                        rippleIntensityScale={1.5}
                        liquid={false}
                        liquidStrength={0.12}
                        liquidRadius={1.2}
                        liquidWobbleSpeed={5}
                        speed={0.5}
                        edgeFade={0.25}
                        transparent
                    />
                </div>

                <Link href={home()} className="relative z-10 flex items-center gap-2 text-lg font-medium">
                    <AppLogoIcon className="size-12 fill-current text-white" />
                    {name}
                </Link>

                <p className="relative z-10 max-w-md text-3xl font-medium leading-snug text-balance font-title">
                    {t('auth:brand_tagline')}
                </p>
            </div>

            {/* form panel */}
            <div className="relative flex flex-col items-center justify-center gap-6 p-6 md:p-10">
                <div className="w-full max-w-sm">
                    <div className="flex flex-col gap-8">
                        <div className="flex flex-col items-center gap-4 lg:items-start">
                            <Link href={home()} className="flex items-center gap-2 font-medium lg:hidden">
                                <AppLogoIcon className="size-9 fill-current" />
                                <span className="sr-only font-title">{title}</span>
                            </Link>

                            <div className="space-y-2 text-center lg:text-left">
                                <h1 className="text-xl font-medium font-title">{title}</h1>
                                <p className="text-sm text-balance text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </div>
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
