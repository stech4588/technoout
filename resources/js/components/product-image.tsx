import { useState } from 'react';
import ProductVisual from './product-visual';

type Props = {
    product: { category?: { name: string } | null };
    src?: string | null;
    alt: string;
    className: string;
    loading?: 'lazy' | 'eager';
};

export default function ProductImage(props: Props) {
    return <ImageWithFallback key={props.src} {...props} />;
}

function ImageWithFallback({ product, src, alt, className, loading }: Props) {
    const [failed, setFailed] = useState(false);

    if (!src || failed || src === '/images/product-placeholder.svg') {
        return <ProductVisual product={product} className="product-visual-surface h-full w-full" />;
    }

    return <img src={src} alt={alt} loading={loading} className={className} onError={() => setFailed(true)} />;
}
