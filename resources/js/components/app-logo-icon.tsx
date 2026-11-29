import type { SVGProps } from 'react';

// A ruled card with a red pencil tick, like public/favicon.svg.
export default function AppLogoIcon(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="4 9 56 46" fill="none" aria-hidden="true" {...props}>
            <rect
                x="8"
                y="13"
                width="48"
                height="38"
                rx="2"
                strokeWidth="2"
                className="fill-card stroke-foreground"
            />
            <path
                d="M13 32h38M13 41h38"
                strokeWidth="2"
                className="stroke-rule"
            />
            <path d="M8 23h48" strokeWidth="3" className="stroke-word-wrong" />
            <path
                d="M20 36l8 9 17-24"
                strokeWidth="5.5"
                strokeLinecap="round"
                strokeLinejoin="round"
                className="stroke-word-wrong"
            />
        </svg>
    );
}
