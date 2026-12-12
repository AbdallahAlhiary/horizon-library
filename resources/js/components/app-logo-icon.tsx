import type { SVGAttributes } from 'react';

/** The sun half-risen over the horizon line, on an ink tile. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 32 32"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            {...props}
        >
            <rect width="32" height="32" rx="7" fill="#1a1f2b" />
            <path d="M8.5 19.5a7.5 7.5 0 0 1 15 0Z" fill="#e3a33b" />
            <path
                d="M5 19.5h22"
                stroke="#f4f5f7"
                strokeWidth="1.75"
                strokeLinecap="round"
            />
            <path
                d="M9 23.25h14M12 26.5h8"
                stroke="#f4f5f7"
                strokeOpacity=".55"
                strokeWidth="1.5"
                strokeLinecap="round"
            />
        </svg>
    );
}
