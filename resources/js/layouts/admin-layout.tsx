import BrandLogo from '@/components/brand-logo';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    FileText,
    Inbox,
    Landmark,
    LayoutDashboard,
    LogOut,
    MapPin,
    Menu,
    Newspaper,
    Package,
    Phone,
    Receipt,
    Search,
    Share2,
    Shield,
    ShoppingCart,
    Tags,
    Truck,
    Users,
    Wallet,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import '../../css/workspace.css';

const SIDEBAR_KEY = 'viatech.admin.sidebarCollapsed';

type NavItem = { name: string; href: string; permission: string; alternatePermission?: string; icon: LucideIcon };
type NavGroup = { label: string; items: NavItem[] };

const NAV_GROUPS: NavGroup[] = [
    { label: 'Workspace', items: [{ name: 'Dashboard', href: '/admin', permission: 'dashboard.view', icon: LayoutDashboard }] },
    {
        label: 'Sales',
        items: [
            { name: 'Sales inquiries', href: '/admin/inquiries', permission: 'inquiries.manage', icon: Inbox },
            { name: 'Customers', href: '/admin/customers', permission: 'inquiries.manage', icon: Users },
            { name: 'Quotations', href: '/admin/quotations', permission: 'quotations.manage', icon: FileText },
        ],
    },
    {
        label: 'Finance',
        items: [
            { name: 'Invoices', href: '/admin/invoices', permission: 'invoices.manage', icon: Receipt },
            { name: 'Customer payments', href: '/admin/payments', permission: 'payments.manage', icon: Wallet },
            { name: 'General ledger', href: '/admin/ledger', permission: 'ledger.view', icon: Landmark },
            { name: 'Bank accounts', href: '/admin/bank-accounts', permission: 'business.manage', icon: Landmark },
        ],
    },
    {
        label: 'Procurement',
        items: [
            { name: 'Suppliers', href: '/admin/vendors', permission: 'vendors.manage', icon: Truck },
            {
                name: 'Purchase requests',
                href: '/admin/procurement/requests',
                permission: 'purchase.manage',
                alternatePermission: 'purchase.approve',
                icon: ClipboardList,
            },
            {
                name: 'Purchase orders',
                href: '/admin/procurement',
                permission: 'purchase.manage',
                alternatePermission: 'purchase.approve',
                icon: ShoppingCart,
            },
        ],
    },
    {
        label: 'Catalog',
        items: [
            { name: 'Products', href: '/admin/products', permission: 'products.manage', icon: Package },
            { name: 'Categories', href: '/admin/categories', permission: 'products.manage', icon: Tags },
        ],
    },
    {
        label: 'Website',
        items: [
            { name: 'Content pages', href: '/admin/pages', permission: 'content.manage', icon: Newspaper },
            { name: 'Locations', href: '/admin/locations', permission: 'business.manage', icon: MapPin },
            { name: 'Contact channels', href: '/admin/contacts', permission: 'business.manage', icon: Phone },
            { name: 'Social links', href: '/admin/social-links', permission: 'business.manage', icon: Share2 },
        ],
    },
    {
        label: 'Administration',
        items: [{ name: 'Business profile', href: '/admin/business', permission: 'business.manage', icon: Building2 }],
    },
];

function initials(name?: string) {
    if (!name) return 'VT';
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

export default function AdminLayout({
    children,
    title,
    backHref,
    backLabel = 'Back',
}: {
    children: React.ReactNode;
    title: string;
    backHref?: string;
    backLabel?: string;
}) {
    const page = usePage<any>();
    const currentUrl = String(page.url || '');
    const permissions: string[] = page.props.auth.user?.permissions || [];
    const roles: string[] = page.props.auth.user?.roles || [];
    const isClient = Boolean(page.props.auth.user?.company && page.props.auth.user.company.slug !== 'viatech');
    const platformAdmin = roles.includes('Super Admin');
    const branchRestricted = page.props.auth.user?.branchRestricted;
    const companyAdmin = !branchRestricted && roles.includes('Company Admin');

    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);

    useEffect(() => {
        try {
            setCollapsed(localStorage.getItem(SIDEBAR_KEY) === '1');
        } catch {
            /* ignore */
        }
    }, []);

    useEffect(() => {
        setMobileOpen(false);
    }, [currentUrl]);

    const toggleCollapsed = () => {
        setCollapsed((value) => {
            const next = !value;
            try {
                localStorage.setItem(SIDEBAR_KEY, next ? '1' : '0');
            } catch {
                /* ignore */
            }
            return next;
        });
    };

    const matrix: string[] | null = page.props.auth.user.matrix;
    const groups = useMemo<NavGroup[]>(() => {
        const visible = NAV_GROUPS.map((group) => ({
            ...group,
            items: group.items.filter((item) => {
                if (branchRestricted && item.href === '/admin/ledger') return false;
                if (matrix) return item.href === '/admin' || matrix.includes(item.href.split('/')[2] + '.view');
                if (isClient) {
                    if (item.href === '/admin') return true;
                    if (item.href === '/admin/customers') return permissions.includes('customers.manage');
                    if (group.label === 'Website' || ['/admin/users', '/admin/bank-accounts'].includes(item.href)) return false;
                }
                return permissions.includes(item.permission) || (item.alternatePermission && permissions.includes(item.alternatePermission));
            }),
        })).filter((group) => group.items.length);
        if (!branchRestricted && (isClient ? companyAdmin : platformAdmin))
            visible.splice(1, 0, {
                label: 'User & Access Management',
                items: [
                    ...(isClient
                        ? [{ name: 'Team & permissions', href: '/admin/company/team', permission: '', icon: Users }]
                        : [
                              { name: 'Users', href: '/admin/users', permission: '', icon: Users },
                              { name: 'Client companies', href: '/admin/companies', permission: '', icon: Building2 },
                          ]),
                    { name: 'Roles & permissions', href: '/admin/access/roles', icon: Shield, permission: '' },
                    { name: 'Activity log', href: '/admin/access/activity', icon: FileText, permission: '' },
                ],
            });
        return visible;
    }, [permissions, isClient, platformAdmin, companyAdmin, branchRestricted, matrix]);
    const path = currentUrl.split('?')[0];
    const activeItem = groups
        .flatMap((g) => g.items)
        .filter((i) =>
            path.endsWith('/billing') ? i.href === '/admin/invoices' : path === i.href || (i.href !== '/admin' && path.startsWith(i.href + '/')),
        )
        .sort((a, b) => b.href.length - a.href.length)[0];
    const section = groups.find((g) => activeItem && g.items.includes(activeItem))?.label;
    const [query, setQuery] = useState('');
    const search = useRef<HTMLDialogElement>(null);
    const sidebar = useRef<HTMLElement>(null);
    const menu = useRef<HTMLButtonElement>(null);
    const matches = groups
        .flatMap((g) => g.items.map((item) => ({ ...item, section: g.label })))
        .filter((i) => (i.name + ' ' + i.section + ' ' + i.href).toLowerCase().includes(query.trim().toLowerCase()));
    function openSearch() {
        setQuery('');
        search.current?.showModal();
        search.current?.querySelector('input')?.focus();
    }
    useEffect(() => {
        function key(e: KeyboardEvent) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                openSearch();
            }
            if (e.key === 'Escape' && !search.current?.open) setMobileOpen(false);
        }
        const wide = matchMedia('(min-width:1024px)');
        const reset = () => setMobileOpen(false);
        wide.addEventListener('change', reset);
        window.addEventListener('keydown', key);
        return () => {
            window.removeEventListener('keydown', key);
            wide.removeEventListener('change', reset);
        };
    }, []);
    useEffect(() => {
        const nav = sidebar.current?.querySelector('nav');
        const active = nav?.querySelector<HTMLElement>('[aria-current]');
        if (nav && active && active.offsetTop + active.offsetHeight > nav.clientHeight) nav.scrollTop = active.offsetTop - nav.clientHeight / 2;
        if (!mobileOpen) return;
        sidebar.current?.querySelector<HTMLButtonElement>('[aria-label="Close navigation"]')?.focus();
        const old = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        const trigger = menu.current;
        return () => {
            document.body.style.overflow = old;
            trigger?.focus();
        };
    }, [mobileOpen, path, collapsed]);
    const userName = page.props.auth.user?.name as string | undefined;

    return (
        <div className={`admin-theme admin-shell ${collapsed ? 'is-collapsed' : ''}`}>
            {mobileOpen ? (
                <button type="button" className="admin-sidebar-backdrop" aria-label="Close navigation" onClick={() => setMobileOpen(false)} />
            ) : null}

            <aside ref={sidebar} id="workspace-nav" className={`admin-sidebar ${mobileOpen ? 'is-open' : ''} ${collapsed ? 'is-collapsed' : ''}`}>
                <div className="admin-sidebar-top">
                    <BrandLogo />
                    <button
                        type="button"
                        className="admin-sidebar-toggle hidden cursor-pointer lg:grid"
                        onClick={toggleCollapsed}
                        aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                        title={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                    >
                        {collapsed ? <ChevronRight className="h-4 w-4" /> : <ChevronLeft className="h-4 w-4" />}
                    </button>
                    <button
                        type="button"
                        className="admin-sidebar-toggle cursor-pointer lg:hidden"
                        onClick={() => setMobileOpen(false)}
                        aria-label="Close navigation"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <nav aria-label="Workspace navigation" className="admin-sidebar-nav">
                    {groups.map((group) => (
                        <div key={group.label} className="admin-nav-group">
                            <p className="admin-nav-label">{group.label}</p>
                            {group.items.map((item) => {
                                const Icon = item.icon;
                                const active = activeItem === item;
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        title={item.name}
                                        aria-label={item.name}
                                        className={`admin-nav-link ${active ? 'is-active' : ''}`}
                                    >
                                        <Icon className="admin-nav-icon" strokeWidth={1.75} />
                                        <span className="admin-nav-text">{item.name}</span>
                                    </Link>
                                );
                            })}
                        </div>
                    ))}
                </nav>
            </aside>

            <main inert={mobileOpen} className="admin-main min-w-0">
                <header className="admin-topbar">
                    <div className="flex min-w-0 items-start gap-3">
                        <button
                            type="button"
                            className="admin-menu-btn cursor-pointer lg:hidden"
                            onClick={() => setMobileOpen(true)}
                            ref={menu}
                            aria-controls="workspace-nav"
                            aria-expanded={mobileOpen}
                            aria-label="Open navigation"
                        >
                            <Menu className="h-5 w-5" />
                        </button>
                        <div className="min-w-0">
                            {backHref ? (
                                <Link href={backHref} className="admin-back-link">
                                    <ArrowLeft className="h-3.5 w-3.5" />
                                    {backLabel}
                                </Link>
                            ) : null}
                            <p className="admin-topbar-kicker">
                                {page.props.auth.user?.company?.name || 'ViaTech'} <span>/</span> {section}
                            </p>
                            <h1 className="admin-topbar-title">{path === activeItem?.href && path !== '/admin' ? activeItem.name : title}</h1>
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-3">
                        <button type="button" onClick={openSearch} className="module-search" aria-label="Search modules">
                            <Search size={16} />
                            <span>Find a module</span>
                            <kbd>Ctrl K</kbd>
                        </button>
                        <div className="admin-user-chip" title={userName}>
                            <span className="admin-user-avatar">{initials(userName)}</span>
                            <span className="admin-user-name">
                                {userName}
                                <small>{page.props.auth.user.roleLabel || roles[0]}</small>
                            </span>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.post('/logout')}
                            className="admin-logout-btn cursor-pointer"
                            title="Sign out"
                            aria-label="Sign out"
                        >
                            <LogOut className="h-4 w-4" />
                            <span className="hidden sm:inline">Sign out</span>
                        </button>
                    </div>
                </header>

                {page.props.flash?.success ? <div className="admin-flash admin-flash-success">{page.props.flash.success}</div> : null}
                {page.props.flash?.error ? <div className="admin-flash admin-flash-error">{page.props.flash.error}</div> : null}

                <div className="admin-content">{children}</div>
            </main>
            <dialog ref={search} className="module-picker" aria-label="Search modules">
                <div>
                    <Search size={19} />
                    <input
                        type="search"
                        aria-label="Module name"
                        placeholder="Search modules…"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && matches.length) {
                                search.current?.close();
                                router.visit(matches[0].href);
                            }
                        }}
                    />
                    <button aria-label="Close search" onClick={() => search.current?.close()}>
                        <X size={18} />
                    </button>
                </div>
                <nav>
                    {matches.map((i) => (
                        <Link key={i.href} href={i.href} onClick={() => search.current?.close()}>
                            <i.icon size={18} />
                            {i.name}
                            <small>{i.section}</small>
                        </Link>
                    ))}
                    {!matches.length && <p>No matching modules</p>}
                </nav>
            </dialog>
        </div>
    );
}
