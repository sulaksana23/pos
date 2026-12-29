import { useState } from 'react';

/** A product picture that shimmers until it has loaded. */
export default function ProductImage({ src, alt }: { src: string; alt: string }) {
    const [loaded, setLoaded] = useState(false);

    return (
        <img
            ref={(image) => {
                if (image?.complete) setLoaded(true);
            }}
            src={src}
            alt={alt}
            loading="lazy"
            onLoad={() => setLoaded(true)}
            onError={() => setLoaded(true)}
            className={`size-full object-cover ${loaded ? '' : 'skeleton'}`}
        />
    );
}
