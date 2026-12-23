"use client";

import { useId } from "react";
import { useTranslations } from "next-intl";

export const MAX_FILES = 5;
const MAX_BYTES = 10 * 1024 * 1024;
const ACCEPT = ".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt";

export function formatSize(bytes: number) {
  return bytes < 1024 * 1024
    ? `${Math.max(1, Math.round(bytes / 1024))} KB`
    : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/** Up to 5 files of 10 MB (checked again by the API). */
export function AttachmentInput({
  files,
  onChange,
  error,
  compact = false,
}: {
  files: File[];
  onChange: (files: File[]) => void;
  error?: string;
  compact?: boolean;
}) {
  const t = useTranslations("Contact");
  const id = useId();
  const tooBig = files.find((f) => f.size > MAX_BYTES);

  return (
    <div className="flex flex-col gap-2">
      <label
        htmlFor={id}
        className={
          compact
            ? "flex size-11 cursor-pointer items-center justify-center rounded-xl border border-black/15 text-lg dark:border-white/20"
            : "flex h-12 cursor-pointer items-center gap-2 self-start rounded-xl border border-dashed border-black/20 px-4 text-sm font-medium dark:border-white/25"
        }
        title={t("attach")}
      >
        <span aria-hidden>📎</span>
        {compact ? <span className="sr-only">{t("attach")}</span> : t("attach")}
      </label>
      <input
        id={id}
        type="file"
        multiple
        accept={ACCEPT}
        className="sr-only"
        onChange={(e) => {
          const picked = Array.from(e.target.files ?? []);
          onChange([...files, ...picked].slice(0, MAX_FILES));
          e.target.value = "";
        }}
      />
      {!compact && <p className="text-xs text-zinc-500">{t("attachHint")}</p>}
      {files.length > 0 && (
        <ul className="flex flex-wrap gap-2">
          {files.map((file, i) => (
            <li
              key={`${file.name}-${i}`}
              className="flex items-center gap-2 rounded-lg bg-black/5 px-3 py-1.5 text-sm dark:bg-white/10"
            >
              <span className="max-w-48 truncate">{file.name}</span>
              <span className="text-xs text-zinc-500">{formatSize(file.size)}</span>
              <button
                type="button"
                onClick={() => onChange(files.filter((_, j) => j !== i))}
                aria-label={t("removeFile", { name: file.name })}
                className="px-1"
              >
                ×
              </button>
            </li>
          ))}
        </ul>
      )}
      {(tooBig || error) && (
        <p className="text-sm text-red-700 dark:text-red-400">
          {tooBig ? t("fileTooBig", { name: tooBig.name }) : error}
        </p>
      )}
    </div>
  );
}
