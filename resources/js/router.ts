import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import ProductsPage from './pages/ProductsPage.vue';
import MaintenancePage from './pages/MaintenancePage.vue';
import ShopifyWebhookLogsPage from './pages/ShopifyWebhookLogsPage.vue';
import PriceResearchPage from './pages/PriceResearchPage.vue';
import PriceResearchRunLogsPage from './pages/PriceResearchRunLogsPage.vue';
import PriceResearchReportsPage from './pages/PriceResearchReportsPage.vue';
import StaffOrdersReportPage from './pages/StaffOrdersReportPage.vue';
import CustomerRetentionReportPage from './pages/CustomerRetentionReportPage.vue';
import ShopifyOrdersPage from './pages/ShopifyOrdersPage.vue';
import ReportsLayoutPage from './pages/ReportsLayoutPage.vue';
import InventoryByMainTypeReportPage from './pages/InventoryByMainTypeReportPage.vue';
import SyncProgressPage from './pages/SyncProgressPage.vue';
import InventoryCheckPage from './pages/InventoryCheckPage.vue';
import InventoryCheckDetailPage from './pages/InventoryCheckDetailPage.vue';
import InventorySitesPage from './pages/InventorySitesPage.vue';
import InventorySiteDetailPage from './pages/InventorySiteDetailPage.vue';
import PurchaseOrdersPage from './pages/PurchaseOrdersPage.vue';
import PurchaseOrderDetailPage from './pages/PurchaseOrderDetailPage.vue';
import PurchaseOrderDetailBetaPage from './pages/PurchaseOrderDetailBetaPage.vue';
import TcgEventsPage from './pages/TcgEventsPage.vue';
import StoreEventsPage from './pages/StoreEventsPage.vue';
import StoreMarketingNotesPage from './pages/StoreMarketingNotesPage.vue';
import PreordersPage from './pages/PreordersPage.vue';
import StorePreordersPage from './pages/StorePreordersPage.vue';
import PlamodRestockPage from './pages/PlamodRestockPage.vue';
import SpecialOrdersPage from './pages/SpecialOrdersPage.vue';
import SpecialOrderDetailPage from './pages/SpecialOrderDetailPage.vue';
import EmployeeInventoryCountPage from './pages/EmployeeInventoryCountPage.vue';
import ProductTaxonomyReviewPage from './pages/ProductTaxonomyReviewPage.vue';
import { currentAccessRole } from './lib/accessRole';

const accessRole = currentAccessRole();
const isEmployee = accessRole === 'employee';

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: isEmployee ? '/employee/inventory-count' : '/products' },
    { path: '/import', redirect: { path: '/products', hash: '#import' } },
    {
        path: '/employee/inventory-count',
        name: 'employee-inventory-count',
        component: EmployeeInventoryCountPage,
    },
    { path: '/products', name: 'products', component: ProductsPage },
    {
        path: '/products/taxonomy',
        name: 'product-taxonomy',
        component: ProductTaxonomyReviewPage,
    },
    { path: '/purchase-orders', name: 'purchase-orders', component: PurchaseOrdersPage },
    { path: '/orders', name: 'shopify-orders', component: ShopifyOrdersPage },
    { path: '/special-orders', name: 'special-orders', component: SpecialOrdersPage },
    {
        path: '/special-orders/new',
        name: 'special-order-new',
        component: SpecialOrderDetailPage,
    },
    {
        path: '/special-orders/:id',
        name: 'special-order-detail',
        component: SpecialOrderDetailPage,
    },
    {
        path: '/purchase-orders/:id/beta',
        name: 'purchase-order-detail-beta',
        component: PurchaseOrderDetailBetaPage,
    },
    {
        path: '/purchase-orders/:id',
        name: 'purchase-order-detail',
        component: PurchaseOrderDetailPage,
    },
    { path: '/inventory-check', name: 'inventory-check', component: InventoryCheckPage },
    {
        path: '/inventory-check/:id',
        name: 'inventory-check-detail',
        component: InventoryCheckDetailPage,
    },
    {
        path: '/inventory-sites',
        name: 'inventory-sites',
        component: InventorySitesPage,
    },
    {
        path: '/inventory-sites/:id',
        name: 'inventory-site-detail',
        component: InventorySiteDetailPage,
    },
    { path: '/inventory-placements', redirect: '/inventory-sites' },
    { path: '/inventory-placements/:id', redirect: '/inventory-sites' },
    { path: '/price-research', name: 'price-research', component: PriceResearchPage },
    {
        path: '/price-research/reports',
        name: 'price-research-reports',
        component: PriceResearchReportsPage,
    },
    {
        path: '/price-research/runs/:id/logs',
        name: 'price-research-run-logs',
        component: PriceResearchRunLogsPage,
    },
    {
        path: '/reports',
        component: ReportsLayoutPage,
        children: [
            { path: '', redirect: { name: 'reports-staff-orders' } },
            {
                path: 'staff-orders',
                name: 'reports-staff-orders',
                component: StaffOrdersReportPage,
            },
            {
                path: 'inventory-by-main-type',
                name: 'reports-inventory-by-main-type',
                component: InventoryByMainTypeReportPage,
            },
            {
                path: 'customer-retention',
                name: 'reports-customer-retention',
                component: CustomerRetentionReportPage,
            },
        ],
    },
    { path: '/sync-progress', name: 'sync-progress', component: SyncProgressPage },
    { path: '/tcg-events', name: 'tcg-events', component: TcgEventsPage },
    { path: '/store-events', name: 'store-events', component: StoreEventsPage },
    { path: '/marketing-notes', name: 'marketing-notes', component: StoreMarketingNotesPage },
    { path: '/preorders', name: 'preorders', component: PreordersPage },
    { path: '/store-preorders', name: 'store-preorders', component: StorePreordersPage },
    { path: '/restocking/plamod', name: 'plamod-restock', component: PlamodRestockPage },
    { path: '/maintenance', name: 'maintenance', component: MaintenancePage },
    { path: '/shopify/webhooks', name: 'shopify-webhooks', component: ShopifyWebhookLogsPage },
];

export const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach((to) => {
    if (!isEmployee) return true;
    if (to.path === '/employee/inventory-count') return true;

    return '/employee/inventory-count';
});
