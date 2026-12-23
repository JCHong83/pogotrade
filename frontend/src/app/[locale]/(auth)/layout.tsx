// Auth pages: edge-to-edge on phones, a centered card from sm up.
export default function AuthLayout({ children }: LayoutProps<"/[locale]">) {
  return (
    <div className="flex flex-1 flex-col px-4 py-8 sm:items-center sm:justify-center sm:px-6 sm:py-16">
      <div className="flex w-full flex-col gap-6 sm:max-w-md sm:rounded-2xl sm:border sm:border-black/10 sm:p-8 sm:shadow-sm dark:sm:border-white/15">
        {children}
      </div>
    </div>
  );
}
