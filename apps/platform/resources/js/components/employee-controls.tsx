import type { ComponentProps } from 'react';

export function EmployeeIconButton({
    className = '',
    ...props
}: ComponentProps<'button'>) {
    return (
        <button
            type="button"
            className={`employee-tool ${className}`}
            {...props}
        />
    );
}

export function CaptureAction({
    label,
    className = '',
    children,
    ...props
}: ComponentProps<'button'> & { label: string }) {
    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            className={`employee-capture-action ${className}`}
            {...props}
        >
            {children}
        </button>
    );
}
