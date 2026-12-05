import {
    BookOpen,
    Calculator,
    ClipboardCheck,
    Factory,
    HardHat,
    Server,
    ShoppingCart,
    Users,
    Wrench,
} from '@lucide/vue';

const icons = {
    purchasing: ShoppingCart,
    maintenance: Wrench,
    quality: ClipboardCheck,
    production: Factory,
    finance: Calculator,
    hr: Users,
    it: Server,
    documents: BookOpen,
};

export function departmentIcon(slug: string) {
    return icons[slug as keyof typeof icons] ?? HardHat;
}
