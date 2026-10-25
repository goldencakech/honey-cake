import type { ReactNode } from 'react';

/** Area tombol utama yang menempel di bawah layar (di atas tab bar). */
export function StickyFooter({ children }: { children: ReactNode }) {
  return (
    <div className="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 mx-auto max-w-md border-t border-beige/80 bg-cream/95 px-4 py-3 backdrop-blur-md">
      {children}
    </div>
  );
}
