
import type { Metadata } from "next";
import { Suspense } from "react";
import { notFound } from "next/navigation";

import PageSectionRenderer from "@/components/PageSectionRenderer";
import { getPageBySlug } from "@/lib/api/pages";

export const metadata: Metadata = {
  title: "Nexa Studio | Digital Experiences",
  description:
    "We create meaningful digital experiences through thoughtful design, modern technology and clear strategy.",
};

async function HomePageContent() {
  const page = await getPageBySlug("home");

  if (!page) {
    notFound();
  }

  return <PageSectionRenderer sections={page.sections} />;
}

function HomePageFallback() {
  return (
    <main className="mx-auto min-h-[60vh] max-w-7xl px-6 py-20">
      <div className="animate-pulse space-y-6">
        <div className="h-5 w-32 rounded bg-neutral-200" />
        <div className="h-12 max-w-2xl rounded bg-neutral-200" />
        <div className="h-5 max-w-xl rounded bg-neutral-200" />
        <div className="h-12 w-40 rounded-full bg-neutral-200" />
      </div>
    </main>
  );
}

export default function HomePage() {
  return (
    <Suspense fallback={<HomePageFallback />}>
      <HomePageContent />
    </Suspense>
  );
}
