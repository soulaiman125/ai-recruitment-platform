import { Head, usePage } from '@inertiajs/react';

import { AnalysisPipeline } from '@/components/landing/analysis-pipeline';
import { BentoFeatures } from '@/components/landing/bento-features';
import { HeroSection } from '@/components/landing/hero-section';
import { LandingNavbar } from '@/components/landing/landing-navbar';
import { ProductTour } from '@/components/landing/product-tour';
import ResumePreview from '@/components/landing/resume-preview';
import { SiteFooter } from '@/components/landing/site-footer';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Resume analysis & candidate matching" />
            <div
                id="top"
                className="min-h-screen scroll-smooth bg-background text-foreground antialiased [&_section[id]]:scroll-mt-16"
            >
                <LandingNavbar auth={auth} />

                <main>
                    <HeroSection />
                    <ResumePreview />
                    <BentoFeatures />
                    <AnalysisPipeline />
                    <div
                        id="tour"
                        className="scroll-mt-16 border-t bg-violet-50/40 dark:bg-violet-950/10"
                    >
                        <ProductTour />
                    </div>
                </main>

                <SiteFooter />
            </div>
        </>
    );
}
