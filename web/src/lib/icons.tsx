import {
  BookOpen, Box, Briefcase, Building, Building2, CalendarCheck, ChartNoAxesColumn, ChartPie, Clapperboard, ClipboardCheck,
  FolderCheck, Gavel, Globe, GraduationCap, House, Inbox, KeyRound, LayoutDashboard, LifeBuoy, ListChecks, Package,
  Palette, PlayCircle, Plug, Presentation, Receipt, ScrollText, Settings, ShieldAlert, ShieldCheck, UserCog, UserPlus, Users, UsersRound,
  Circle, CircleUser, FileText, IdCard, Trophy, WandSparkles, type LucideIcon,
} from 'lucide-react';

/** Icons named in api/config/navigation.php. Only these are bundled. */
const ICONS: Record<string, LucideIcon> = {
  'book-open': BookOpen, box: Box, briefcase: Briefcase, building: Building, 'building-2': Building2, 'calendar-check': CalendarCheck,
  'chart-no-axes-column': ChartNoAxesColumn, 'chart-pie': ChartPie, clapperboard: Clapperboard,
  'clipboard-check': ClipboardCheck, 'folder-check': FolderCheck, gavel: Gavel, globe: Globe, 'graduation-cap': GraduationCap,
  house: House, inbox: Inbox, 'key-round': KeyRound, 'layout-dashboard': LayoutDashboard, 'life-buoy': LifeBuoy,
  'list-checks': ListChecks, package: Package, palette: Palette, 'play-circle': PlayCircle, plug: Plug, presentation: Presentation,
  receipt: Receipt, 'scroll-text': ScrollText, settings: Settings, 'shield-check': ShieldCheck, 'shield-alert': ShieldAlert, 'user-cog': UserCog, 'user-plus': UserPlus,
  users: Users, 'users-round': UsersRound, 'wand-sparkles': WandSparkles, trophy: Trophy, 'circle-user': CircleUser, // U1-3
  'file-text': FileText, 'id-card': IdCard, // 5c-2
};

export const navIcon = (name: string): LucideIcon => ICONS[name] ?? Circle;
