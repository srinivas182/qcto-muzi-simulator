import {
  Banknote, Battery, Bot, Bug, Calendar, ChartColumn, Check, Clock, Cloud, Code, Cpu, Database, Drill, Flame, Glasses, Hand, Handshake, Headset, Lightbulb,
  ListChecks, Laptop, Lock, Mail, Map, MessageCircle, Monitor, Network, Plane, Plug, Printer, Receipt, Recycle, Rocket, Search, Server, Settings, Shield,
  Smartphone, Star, Ticket, TriangleAlert, User, UserRound, Users, Wind, Wrench, X, Zap, type LucideIcon,
} from 'lucide-react';
import type { ExplainerIcon } from '@simuwork/core';

/** The explainer's picture library, drawn as icons (W4). */
export const EXPLAINER_ICON: Record<ExplainerIcon, LucideIcon> = {
  tool: Wrench, screwdriver: Drill, phone: Smartphone, laptop: Laptop, monitor: Monitor, printer: Printer, network: Network, server: Server, cloud: Cloud,
  lock: Lock, shield: Shield, warning: TriangleAlert, fire: Flame, plug: Plug, battery: Battery, bolt: Zap, chip: Cpu, drone: Plane, robot: Bot, code: Code,
  bug: Bug, chart: ChartColumn, database: Database, headset: Headset, chat: MessageCircle, person: User, team: Users, customer: UserRound, clock: Clock,
  calendar: Calendar, money: Banknote, receipt: Receipt, checklist: ListChecks, ticket: Ticket, mail: Mail, idea: Lightbulb, check: Check, cross: X,
  search: Search, gear: Settings, recycle: Recycle, glove: Hand, goggles: Glasses, map: Map, wind: Wind, star: Star, rocket: Rocket, handshake: Handshake,
};

/** A warm colour per scene, so each step feels different (text stays in ink, the colour is decoration). */
export const SCENE_TINTS = ['#6D5EF6', '#0EA5A4', '#F59E0B', '#EC4899', '#22A06B', '#3B82F6'];
