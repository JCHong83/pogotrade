"use client";

import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { Link, usePathname } from "@/i18n/navigation";
import { AuthNav } from "./auth/auth-nav";
import { LanguageSwitcher } from "./language-switcher";

type Props = {
  openLabel: string;
  closeLabel: string;
  links: { href: string; label: string }[];
};

export function MobileMenu({ openLabel, closeLabel, links }: Props) {
  const [open, setOpen] = useState(false);
  const pathname = usePathname();
  const [lastPath, setLastPath] = useState(pathname);

  // Close the menu after navigating.
  if (pathname !== lastPath) {
    setLastPath(pathname);
    setOpen(false);
  }

  // Keep the page from scrolling behind the open menu.
  useEffect(() => {
    document.body.style.overflow = open ? "hidden" : "";
    return () => {
      document.body.style.overflow = "";
    };
  }, [open]);

  return (
    <div className="md:hidden">
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-controls="mobile-menu"
        aria-label={open ? closeLabel : openLabel}
        className="-mr-2 flex size-12 items-center justify-center rounded-xl hover:bg-black/5 dark:hover:bg-white/10"
      >
        <svg
          viewBox="0 0 24 24"
          className="size-6"
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          aria-hidden
        >
          {open ? (
            <path strokeLinecap="round" d="M6 6l12 12M18 6L6 18" />
          ) : (
            <path strokeLinecap="round" d="M4 7h16M4 12h16M4 17h16" />
          )}
        </svg>
      </button>

      {/* Portal to <body>: the header's backdrop blur would otherwise clip a fixed panel. */}
      {open &&
        createPortal(
          <div
            id="mobile-menu"
            className="bg-background fixed inset-x-0 top-14 bottom-0 z-40 flex flex-col gap-6 overflow-y-auto px-4 pt-4 pb-8"
          >
            <nav className="flex flex-col">
              {links.map((link) => (
                <Link
                  key={link.href}
                  href={link.href}
                  className="border-b border-black/10 py-4 text-lg font-medium dark:border-white/10"
                >
                  {link.label}
                </Link>
              ))}
            </nav>
            <div className="flex flex-col gap-3">
              <AuthNav stacked />
            </div>
            <LanguageSwitcher fullWidth />
          </div>,
          document.body,
        )}
    </div>
  );
}
