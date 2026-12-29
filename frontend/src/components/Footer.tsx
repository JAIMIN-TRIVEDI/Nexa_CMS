
import Link from "next/link";

export default function Footer() {
  return (
    <footer className="bg-neutral-950 text-white">
      <div className="mx-auto max-w-7xl px-6 py-16 lg:px-10">

        <div className="grid gap-12 md:grid-cols-2">

          <div>
            <Link href="/" className="text-3xl font-bold tracking-tight">
              nexa<span className="text-violet-400">.</span>
            </Link>

            <p className="mt-5 max-w-sm text-sm leading-7 text-neutral-400">
              We create thoughtful digital experiences
              that help ambitious businesses move forward.
            </p>
          </div>

          <div className="grid grid-cols-2 gap-8">
            <div>
              <h3 className="mb-5 text-sm font-semibold">
                Explore
              </h3>

              <div className="flex flex-col gap-3 text-sm text-neutral-400">
                <Link href="/">Home</Link>
                <Link href="/about">About</Link>
                <Link href="/services">Services</Link>
                <Link href="/contact">Contact</Link>
              </div>
            </div>

            <div>
              <h3 className="mb-5 text-sm font-semibold">
                Get in touch
              </h3>

              <a
                href="mailto:hello@nexastudio.example"
                className="text-sm text-neutral-400 hover:text-white"
              >
                hello@nexastudio.example
              </a>
            </div>
          </div>

        </div>

        <div className="mt-16 border-t border-white/10 pt-7">
          <p className="text-xs text-neutral-500">
            © 2026 Nexa Studio. All rights reserved.
          </p>
        </div>

      </div>
    </footer>
  );
}
