import type { ComponentType } from 'react';
import type { ExplainerIcon } from '@simuwork/core';
import IWrench from 'lucide-react-native/icons/wrench';
import IDrill from 'lucide-react-native/icons/drill';
import ISmartphone from 'lucide-react-native/icons/smartphone';
import ILaptop from 'lucide-react-native/icons/laptop';
import IMonitor from 'lucide-react-native/icons/monitor';
import IPrinter from 'lucide-react-native/icons/printer';
import INetwork from 'lucide-react-native/icons/network';
import IServer from 'lucide-react-native/icons/server';
import ICloud from 'lucide-react-native/icons/cloud';
import ILock from 'lucide-react-native/icons/lock';
import IShield from 'lucide-react-native/icons/shield';
import ITriangleAlert from 'lucide-react-native/icons/triangle-alert';
import IFlame from 'lucide-react-native/icons/flame';
import IPlug from 'lucide-react-native/icons/plug';
import IBattery from 'lucide-react-native/icons/battery';
import IZap from 'lucide-react-native/icons/zap';
import ICpu from 'lucide-react-native/icons/cpu';
import IPlane from 'lucide-react-native/icons/plane';
import IBot from 'lucide-react-native/icons/bot';
import ICode from 'lucide-react-native/icons/code';
import IBug from 'lucide-react-native/icons/bug';
import IChartColumn from 'lucide-react-native/icons/chart-column';
import IDatabase from 'lucide-react-native/icons/database';
import IHeadset from 'lucide-react-native/icons/headset';
import IMessageCircle from 'lucide-react-native/icons/message-circle';
import IUser from 'lucide-react-native/icons/user';
import IUsers from 'lucide-react-native/icons/users';
import IUserRound from 'lucide-react-native/icons/user-round';
import IClock from 'lucide-react-native/icons/clock';
import ICalendar from 'lucide-react-native/icons/calendar';
import IBanknote from 'lucide-react-native/icons/banknote';
import IReceipt from 'lucide-react-native/icons/receipt';
import IListChecks from 'lucide-react-native/icons/list-checks';
import ITicket from 'lucide-react-native/icons/ticket';
import IMail from 'lucide-react-native/icons/mail';
import ILightbulb from 'lucide-react-native/icons/lightbulb';
import ICheck from 'lucide-react-native/icons/check';
import IX from 'lucide-react-native/icons/x';
import ISearch from 'lucide-react-native/icons/search';
import ISettings from 'lucide-react-native/icons/settings';
import IRecycle from 'lucide-react-native/icons/recycle';
import IHand from 'lucide-react-native/icons/hand';
import IGlasses from 'lucide-react-native/icons/glasses';
import IMap from 'lucide-react-native/icons/map';
import IWind from 'lucide-react-native/icons/wind';
import IStar from 'lucide-react-native/icons/star';
import IRocket from 'lucide-react-native/icons/rocket';
import IHandshake from 'lucide-react-native/icons/handshake';

type Icon = ComponentType<{ size?: number; color?: string; strokeWidth?: number }>;

/** The explainer's picture library on the phone (W4), one icon file each (Metro does not tree-shake). */
export const EXPLAINER_ICON: Record<ExplainerIcon, Icon> = {
  tool: IWrench,
  screwdriver: IDrill,
  phone: ISmartphone,
  laptop: ILaptop,
  monitor: IMonitor,
  printer: IPrinter,
  network: INetwork,
  server: IServer,
  cloud: ICloud,
  lock: ILock,
  shield: IShield,
  warning: ITriangleAlert,
  fire: IFlame,
  plug: IPlug,
  battery: IBattery,
  bolt: IZap,
  chip: ICpu,
  drone: IPlane,
  robot: IBot,
  code: ICode,
  bug: IBug,
  chart: IChartColumn,
  database: IDatabase,
  headset: IHeadset,
  chat: IMessageCircle,
  person: IUser,
  team: IUsers,
  customer: IUserRound,
  clock: IClock,
  calendar: ICalendar,
  money: IBanknote,
  receipt: IReceipt,
  checklist: IListChecks,
  ticket: ITicket,
  mail: IMail,
  idea: ILightbulb,
  check: ICheck,
  cross: IX,
  search: ISearch,
  gear: ISettings,
  recycle: IRecycle,
  glove: IHand,
  goggles: IGlasses,
  map: IMap,
  wind: IWind,
  star: IStar,
  rocket: IRocket,
  handshake: IHandshake,
};

export const SCENE_TINTS = ['#6D5EF6', '#0EA5A4', '#F59E0B', '#EC4899', '#22A06B', '#3B82F6'];
