import type { ReactNode } from 'react';

// Keep the same visual and keyboard order when related actions belong to separate forms.
export function FormActions({ children }: { children: ReactNode }) {
    return (
        <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:flex-wrap sm:items-start">{children}</div>
    );
}
