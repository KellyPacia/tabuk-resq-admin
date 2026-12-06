import { Link } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthTabukLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh bg-white text-[#14213D] lg:grid-cols-2">
            <aside className="hidden flex-col justify-between bg-[#14213D] p-14 text-white lg:flex">
                <div>
                    <Link
                        href={home()}
                        className="text-[28px] font-bold tracking-wide text-white"
                    >
                        TABUK RESQ
                    </Link>
                    <p className="mt-1.5 max-w-[360px] text-sm leading-snug text-[#CFD8E8]">
                        Emergency Incident Reporting, Dispatch, and Monitoring
                        System
                    </p>
                </div>

                <div>
                    <h2 className="mb-3 max-w-[440px] text-[32px] leading-tight font-semibold">
                        One report. One dispatch. One record for every road
                        accident.
                    </h2>
                    <p className="text-sm text-[#CFD8E8]">
                        Admin dashboard for CDRRMO Tabuk City.
                    </p>
                </div>

                <p className="text-sm text-[#CFD8E8]">
                    Staff access only. Citizens and responders use the mobile
                    apps.
                </p>
            </aside>

            <main className="flex items-center justify-center px-6 py-10 sm:px-10">
                <div className="w-full max-w-[400px]">
                    <h1 className="text-[28px] font-semibold">{title}</h1>
                    <p className="mt-1.5 mb-5 text-sm text-[#4A5568]">
                        {description}
                    </p>
                    {children}
                </div>
            </main>
        </div>
    );
}
