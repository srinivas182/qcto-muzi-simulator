/**
 * Scene catalogue (Sprint 6.1): the objects of each ready-made scene, how each starts, its label in the four
 * languages, and whether a learner can touch it. Small on purpose (it ships with the app shell); the 3D props
 * live with the 3D view (web/src/sim/scenes).
 *
 * The server keeps the same object lists in api/resources/scenes.json, checked by a test.
 */
export type SceneLocale = 'en' | 'zu' | 'xh' | 'af';
export interface SceneObject { start: string; label: Record<SceneLocale, string>; /** shown only, not touched (a screen, a status lamp) */ display?: boolean }
/** `detail_kb`: download for the Detailed look (0: shapes only, so the switch is hidden). */
export interface SceneInfo { id: string; title: string; programmes: string[]; detail_kb?: number; objects: Record<string, SceneObject> }

const o = (start: string, en: string, zu: string, xh: string, af: string, display = false): SceneObject => ({ start, label: { en, zu, xh, af }, ...(display ? { display } : {}) });

export const SCENE_INFO: Record<string, SceneInfo> = {
  'pc-bench': { id: 'pc-bench', title: 'PC repair bench', programmes: ['technical-support', 'laptop-pc-repair'], objects: {
    'pc-power': o('idle', 'PC power button', 'Inkinobho yokuvula i-PC', 'Iqhosha lokuvula i-PC', 'Rekenaar se aan-knoppie'),
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'case-panel': o('closed', 'Side panel of the case', 'Uhlangothi lwekhesi', 'Icala lekhesi', 'Sypaneel van die kas'),
    'ram-old': o('in', 'Faulty RAM stick', 'I-RAM enephutha', 'I-RAM enempazamo', 'Foutiewe RAM-stokkie'),
    'ram-new': o('bench', 'New RAM stick', 'I-RAM entsha', 'I-RAM entsha', 'Nuwe RAM-stokkie'),
    'slot-a1': o('full', 'Memory slot A1', 'Isikhala sememori A1', 'Indawo yememori A1', 'Geheuegleuf A1'),
    monitor: o('off', 'Monitor', 'Isikrini', 'Isikrini', 'Monitor', true),
    screwdriver: o('bench', 'Screwdriver', 'Isikulufo', 'Isikrufu', 'Skroewedraaier'),
    'psu-cable': o('in', 'Power cable at the back', 'Ikhebuli lamandla ngemuva', 'Intambo yombane ngasemva', 'Kragkabel agter'),
  } },
  'laptop-bench': { id: 'laptop-bench', title: 'Laptop repair bench', programmes: ['laptop-pc-repair', 'technical-support'], objects: {
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    charger: o('in', 'Laptop charger', 'Ishaja ye-laptop', 'Itshaja ye-laptop', 'Skootrekenaarlaaier'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'laptop-lid': o('open', 'Laptop lid', 'Isivalo se-laptop', 'Isiciko se-laptop', 'Skootrekenaardeksel'),
    'laptop-power': o('off', 'Laptop power button', 'Inkinobho yamandla ye-laptop', 'Iqhosha lombane le-laptop', 'Skootrekenaar-kragknoppie'),
    'bottom-panel': o('closed', 'Bottom cover', 'Isembozo esingezansi', 'Isigqubuthelo esingezantsi', 'Onderste deksel'),
    battery: o('connected', 'Internal battery connector', 'Isixhumi sebhethri sangaphakathi', 'Isidibanisi sebhetri sangaphakathi', 'Interne batteryverbinding'),
    'ssd-old': o('in', 'Failing SSD', 'I-SSD ehlulekayo', 'I-SSD esilelayo', 'Foutiewe SSD'),
    'ssd-new': o('bench', 'New SSD', 'I-SSD entsha', 'I-SSD entsha', 'Nuwe SSD'),
    'm2-slot': o('full', 'M.2 slot', 'Isikhala se-M.2', 'Isithuba se-M.2', 'M.2-gleuf'),
    screwdriver: o('bench', 'Precision screwdriver', 'Isikulufo esincane', 'Isikrufu esincinci', 'Presisie-skroewedraaier'),
    multimeter: o('bench', 'Multimeter', 'I-multimeter', 'I-multimeter', 'Multimeter'),
    screen: o('off', 'Laptop screen', 'Isikrini se-laptop', 'Isikrini se-laptop', 'Skootrekenaarskerm', true),
  } },
  'phone-bench': { id: 'phone-bench', title: 'Cellphone repair bench', programmes: ['cellphone-repair'], objects: {
    'phone-power': o('on', 'Phone power button', 'Inkinobho yamandla yefoni', 'Iqhosha lombane lefowuni', 'Foon-kragknoppie'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'heat-pad': o('off', 'Heat pad', 'Iphedi yokushisa', 'Iphedi yobushushu', 'Hittepad'),
    'suction-cup': o('bench', 'Suction cup', 'Inkomishi yokumunca', 'Ikomityi yokutsala', 'Suigkoppie'),
    spudger: o('bench', 'Plastic spudger', 'Ithuluzi lepulasitiki lokuvula', 'Isixhobo seplastiki sokuvula', 'Plastiese wigstok'),
    'screen-old': o('in', 'Cracked screen', 'Isikrini esiqhekekile', 'Isikrini esiqhekekileyo', 'Gekraakte skerm'),
    'screen-new': o('bench', 'New screen', 'Isikrini esisha', 'Isikrini esitsha', 'Nuwe skerm'),
    'battery-plug': o('connected', 'Battery connector', 'Isixhumi sebhethri', 'Isidibanisi sebhetri', 'Batteryverbinding'),
    'usb-meter': o('bench', 'USB power meter', 'Imitha yamandla ye-USB', 'Imitha yombane ye-USB', 'USB-kragmeter'),
    tray: o('empty', 'Screw tray', 'Itreyi yezikulufo', 'Itreyi yezikrufu', 'Skroefbakkie'),
    display: o('cracked', 'Phone display', 'Isibonisi sefoni', 'Umboniso wefowuni', 'Foonskerm', true),
  } },
  'robot-cell': { id: 'robot-cell', title: 'Robot cell', programmes: ['robotics'], objects: {
    estop: o('released', 'Emergency stop', 'Isimiso esiphuthumayo', 'Ukumisa okungxamisekileyo', 'Noodstop'),
    isolator: o('on', 'Main isolator', 'Isihlukanisi esikhulu', 'Isahluli esikhulu', 'Hoofisoleerder'),
    padlock: o('bench', 'Personal lock-out padlock', 'Ingidi yomuntu yokukhiya', 'Iqhagi lomntu lokutshixa', 'Persoonlike uitsluitslot'),
    tag: o('bench', 'Danger tag', 'Ithegi yengozi', 'Ithegi yengozi', 'Gevaarkaartjie'),
    'guard-door': o('closed', 'Guard door', 'Umnyango wokuvikela', 'Ucango lokhuselo', 'Skermdeur'),
    pendant: o('auto', 'Teach pendant', 'I-teach pendant', 'I-teach pendant', 'Leerhanger'),
    arm: o('running', 'Robot arm', 'Ingalo yerobhothi', 'Ingalo yerobhothi', 'Robotarm'),
    gripper: o('worn', 'Gripper fingers', 'Iminwe yokubamba', 'Iminwe yokubamba', 'Gryperveers'),
    'gripper-new': o('bench', 'New gripper fingers', 'Iminwe emisha yokubamba', 'Iminwe emitsha yokubamba', 'Nuwe gryperveers'),
    tester: o('bench', 'Voltage tester', 'Isihloli sikagesi', 'Isivavanyi sombane', 'Spanningstoetser'),
    lamp: o('green', 'Status lamp', 'Isibani sesimo', 'Isibane semeko', 'Statuslamp', true),
  } },
  'drone-bench': { id: 'drone-bench', title: 'Drone workshop', programmes: ['drone-piloting-repairs'], objects: {
    'drone-power': o('off', 'Drone power button', 'Inkinobho yamandla ye-drone', 'Iqhosha lombane le-drone', 'Hommeltuig-kragknoppie'),
    battery: o('in', 'Flight battery (LiPo)', 'Ibhethri yokundiza (LiPo)', 'Ibhetri yokubhabha (LiPo)', 'Vlugbattery (LiPo)'),
    'lipo-bag': o('empty', 'Fire-safe LiPo bag', 'Isikhwama se-LiPo esivikela umlilo', 'Ingxowa ye-LiPo ekhusela umlilo', 'Brandveilige LiPo-sak'),
    'prop-damaged': o('on', 'Chipped propeller', 'Uphephela olulimele', 'Ipropela eyonakeleyo', 'Geskilferde skroef'),
    'prop-new': o('bench', 'New propeller', 'Uphephela olusha', 'Ipropela entsha', 'Nuwe skroef'),
    'motor-mount': o('empty', 'Motor shaft', 'Isiqu senjini', 'Isiqu senjini', 'Motoras'),
    controller: o('off', 'Remote controller', 'Isilawuli kude', 'Isilawuli kude', 'Afstandbeheerder'),
    'gimbal-clamp': o('on', 'Gimbal clamp', 'Isibambo se-gimbal', 'Isibambo se-gimbal', 'Gimbal-klamp'),
    checklist: o('open', 'Pre-flight checklist', 'Uhlu lokuhlola ngaphambi kokundiza', 'Uluhlu lokujonga phambi kokubhabha', 'Voorvlug-kontrolelys'),
    screwdriver: o('bench', 'Hex driver', 'Isikulufo se-hex', 'Isikrufu se-hex', 'Seskantsleutel'),
    status: o('off', 'Drone status light', 'Isibani sesimo se-drone', 'Isibane semeko se-drone', 'Hommeltuig-statuslig', true),
  } },
};

/** Object id → start state, per scene (what the scenario engine needs). */
export const SCENES: Record<string, Record<string, string>> = Object.fromEntries(
  Object.entries(SCENE_INFO).map(([id, s]) => [id, Object.fromEntries(Object.entries(s.objects).map(([k, v]) => [k, v.start]))]),
);

/** An object's label in a language (English if there is none). */
export function objectLabel(scene: string, id: string, locale: string): string {
  const obj = SCENE_INFO[scene]?.objects[id];
  return obj ? obj.label[(locale as SceneLocale)] || obj.label.en : id;
}

/** The objects a learner can touch, for the 2D view (shown-only objects like screens are left out). */
export function touchableIn(scene: string): string[] {
  return Object.entries(SCENE_INFO[scene]?.objects ?? {}).filter(([, v]) => !v.display).map(([k]) => k);
}
