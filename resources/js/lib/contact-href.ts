export function contactHref(type: string, value: string) {
    if (type === 'email') return `mailto:${value}`;

    if (type === 'whatsapp') {
        const number = value.trim().replace(/[\s()-]/g, '').replace(/^(?:\+|00)/, '');
        return /^[1-9]\d{6,14}$/.test(number) ? `https://wa.me/${number}` : undefined;
    }

    if (['phone', 'mobile', 'fax'].includes(type)) {
        return `tel:${value.replace(/[^\d+]/g, '')}`;
    }

    return value.startsWith('http') ? value : undefined;
}
