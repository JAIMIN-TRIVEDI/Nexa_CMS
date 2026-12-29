
import Link from "next/link";

const navigation = [
  { label: "Home", href: "/" },
  { label: "About", href: "/about" },
  { label: "Services", href: "/services" },
  { label: "Contact", href: "/contact" },
];

export default function Navbar() {
  return (
    <header className="sticky top-0 z-50 border-b border-black/5 bg-[#faf9f6]/90 backdrop-blur-xl">
      <nav className="mx-auto flex max-w-7xl items-center justify-between px-6 py-5 lg:px-10">

        <Link href="/" className="text-2xl font-bold tracking-tight">
          nexa<span className="text-violet-600">.</span>
        </Link>

        <div className="hidden items-center gap-9 md:flex">
          {navigation.map((item) => (
            <Link
              key={item.href}
              href={item.href}
              className="text-sm font-medium text-neutral-600 transition hover:text-violet-600"
            >
              {item.label}
            </Link>
          ))}
        </div>

        <Link
          href="/contact"
          className="rounded-full bg-neutral-950 px-5 py-3 text-sm font-semibold text-white transition hover:bg-violet-700"
        >
          Let&apos;s talk <span aria-hidden="true">↗</span>
        </Link>

      </nav>

      <div className="flex justify-center gap-6 border-t border-black/5 px-4 py-3 md:hidden">
        {navigation.map((item) => (
          <Link
            key={item.href}
            href={item.href}
            className="text-xs font-medium text-neutral-600 hover:text-violet-600"
          >
            {item.label}
          </Link>
        ))}
      </div>
    </header>
  );
}
