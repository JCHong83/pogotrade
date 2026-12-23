/* eslint-disable @next/next/no-img-element -- images are already resized WebP variants from the API */

/** Image served by the backend (already resized), lazy-loaded. */
export function RemoteImage({ alt, ...props }: React.ComponentProps<"img"> & { alt: string }) {
  return <img alt={alt} loading="lazy" decoding="async" {...props} />;
}
