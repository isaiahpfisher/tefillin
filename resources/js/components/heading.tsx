// The page's own heading, or with "small", a heading for one part of it.
export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header className={variant === 'small' ? '' : 'mb-6 space-y-1'}>
            {variant === 'small' ? (
                <h2 className="mb-0.5 text-base font-medium">{title}</h2>
            ) : (
                <h1 className="font-display text-4xl text-balance">{title}</h1>
            )}
            {description && (
                <p className="text-sm text-muted-foreground">{description}</p>
            )}
        </header>
    );
}
