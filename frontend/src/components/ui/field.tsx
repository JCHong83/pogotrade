"use client";

import { useId, useState } from "react";
import { useTranslations } from "next-intl";
import { cn } from "@/lib/cn";

type FieldProps = React.ComponentProps<"input"> & {
  label: string;
  error?: string;
  hint?: React.ReactNode;
};

export function Field({ label, error, hint, className, type = "text", ...props }: FieldProps) {
  const id = useId();
  const t = useTranslations("Form");
  const [visible, setVisible] = useState(false);
  const isPassword = type === "password";
  const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;

  return (
    <div className={cn("flex flex-col gap-1.5", className)}>
      <label htmlFor={id} className="text-sm font-medium">
        {label}
      </label>
      <div className="relative">
        <input
          id={id}
          type={isPassword && visible ? "text" : type}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
          // text-base (16px) stops iOS Safari from zooming into the field.
          className={cn(
            "focus:ring-foreground/20 h-12 w-full rounded-xl border bg-transparent px-4 text-base transition outline-none focus:ring-2",
            error ? "border-red-500" : "border-black/15 dark:border-white/20",
            isPassword && "pr-20",
          )}
          {...props}
        />
        {isPassword && (
          <button
            type="button"
            onClick={() => setVisible((v) => !v)}
            className="absolute inset-y-0 right-0 px-4 text-sm text-zinc-600 dark:text-zinc-400"
          >
            {visible ? t("hide") : t("show")}
          </button>
        )}
      </div>
      {error ? (
        <p id={`${id}-error`} className="text-sm text-red-600 dark:text-red-400">
          {error}
        </p>
      ) : hint ? (
        <p id={`${id}-hint`} className="text-sm text-zinc-600 dark:text-zinc-400">
          {hint}
        </p>
      ) : null}
    </div>
  );
}

export function Checkbox({
  label,
  error,
  ...props
}: React.ComponentProps<"input"> & { label: React.ReactNode; error?: string }) {
  const id = useId();

  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={id} className="flex min-h-12 cursor-pointer items-center gap-3 text-sm">
        <input id={id} type="checkbox" className="size-5 shrink-0 accent-current" {...props} />
        <span>{label}</span>
      </label>
      {error && <p className="text-sm text-red-600 dark:text-red-400">{error}</p>}
    </div>
  );
}

const control =
  "w-full rounded-xl border bg-transparent px-4 text-base outline-none transition focus:ring-2 focus:ring-foreground/20";

function FieldShell({
  id,
  label,
  error,
  hint,
  className,
  children,
}: {
  id: string;
  label: string;
  error?: string;
  hint?: React.ReactNode;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <div className={cn("flex flex-col gap-1.5", className)}>
      <label htmlFor={id} className="text-sm font-medium">
        {label}
      </label>
      {children}
      {error ? (
        <p id={`${id}-error`} className="text-sm text-red-600 dark:text-red-400">
          {error}
        </p>
      ) : hint ? (
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{hint}</p>
      ) : null}
    </div>
  );
}

export function SelectField({
  label,
  error,
  hint,
  className,
  options,
  placeholder,
  ...props
}: React.ComponentProps<"select"> & {
  label: string;
  error?: string;
  hint?: React.ReactNode;
  placeholder?: string;
  options: { value: string; label: string }[];
}) {
  const id = useId();
  return (
    <FieldShell id={id} label={label} error={error} hint={hint} className={className}>
      <select
        id={id}
        aria-invalid={error ? true : undefined}
        className={cn(
          control,
          "h-12",
          error ? "border-red-500" : "border-black/15 dark:border-white/20",
        )}
        {...props}
      >
        {placeholder !== undefined && <option value="">{placeholder}</option>}
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </FieldShell>
  );
}

export function TextareaField({
  label,
  error,
  hint,
  className,
  ...props
}: React.ComponentProps<"textarea"> & { label: string; error?: string; hint?: React.ReactNode }) {
  const id = useId();
  return (
    <FieldShell id={id} label={label} error={error} hint={hint} className={className}>
      <textarea
        id={id}
        aria-invalid={error ? true : undefined}
        className={cn(
          control,
          "min-h-40 py-3 leading-relaxed",
          error ? "border-red-500" : "border-black/15 dark:border-white/20",
        )}
        {...props}
      />
    </FieldShell>
  );
}
