import type { SVGAttributes } from 'react';

/**
 * The Lumora mark: a sun rising over the horizon ("Lumora" means light).
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 48 48"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            focusable="false"
            {...props}
        >
            <rect width="48" height="48" rx="13" fill="#082A2C" />
            <path d="M15 31a9 9 0 0 1 18 0z" fill="#F0A63A" />
            <g
                fill="none"
                stroke="#F7C97E"
                strokeWidth="2.6"
                strokeLinecap="round"
            >
                <path d="M24 14v4" />
                <path d="M12 19l2.8 2.8" />
                <path d="M36 19l-2.8 2.8" />
            </g>
            <path
                d="M11 31h26"
                fill="none"
                stroke="#FBF8F2"
                strokeWidth="2.6"
                strokeLinecap="round"
            />
        </svg>
    );
}
