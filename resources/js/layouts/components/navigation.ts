export type NavigationLink = { href: string; label: string };

const administration: NavigationLink[] = [
    { href: '/eet/queue', label: 'Fronta EET' },
    { href: '/eet/transactions', label: 'Audit EET' },
    { href: '/exports', label: 'Export pro účetní' },
    { href: '/settings/users', label: 'Uživatelé' },
    { href: '/settings/company', label: 'Nastavení firmy' },
    { href: '/settings/series', label: 'Nastavení účetních řad' },
    { href: '/settings/certificates', label: 'Certifikáty' },
    { href: '/audit', label: 'Protokol událostí' },
];

/** What the menu offers. The server still authorizes every page. */
export function menuLinks(role: string | null, twoFactor: boolean): NavigationLink[] {
    return [
        ...(role === 'admin' ? administration : []),
        { href: '/companies', label: 'Firmy' },
        ...(twoFactor ? [{ href: '/two-factor/setup', label: 'Dvoufázové ověření' }] : []),
    ];
}
