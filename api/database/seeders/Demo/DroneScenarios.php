<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Drone Piloting and Repairs (Sprint C1.5): the pre-flight bench before a farm survey, and planning the job with the
 * client. Written by Mayura Consultancy Services from the programme's duty areas (DRN-1 to DRN-7) and common
 * remotely piloted aircraft practice. South African rules (SACAA Part 101) must be confirmed by Muzi's expert;
 * the scenarios teach the habits (authorisation, airspace, permission, privacy) without quoting regulation numbers.
 *
 * Published for the demo with NO expert review on record.
 */
final class DroneScenarios
{
    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, outcomes: list<string>, content: array<string, mixed>}> */
    public const ALL = [
        [
            'code' => 'DRN-S01', 'title' => 'Pre-flight checks before a farm survey', 'minutes' => 10, 'weight' => 2, 'outcomes' => ['DRN-1.2', 'DRN-1.4', 'DRN-2.1', 'DRN-3.1', 'DRN-5.1', 'DRN-5.2', 'DRN-6.1', 'DRN-6.2'],
            'summary' => 'Check the airspace and the wind, inspect the drone and its battery, deal with what you find (a swollen battery or a chipped propeller), calibrate and log it.',
            'content' => ['scene' => 'drone-bench', 'pass_mark' => 70,
                'job' => ['minutes' => 10, 'customer' => 'A crop survey of the Botha farm this morning. The client is waiting at the gate. Do your pre-flight checks.'],
                'variants' => [['id' => 'lipo', 'label' => 'Swollen flight battery', 'start' => ['cells' => 'swollen']], ['id' => 'prop', 'label' => 'Chipped propeller', 'start' => []]],
                'steps' => [
                    ['id' => 'airspace', 'type' => 'tap', 'target' => 'map', 'prompt' => 'Open the airspace map: check no-fly zones and notices for today.', 'sets' => ['map' => 'checked'], 'outcome' => 'DRN-1.2',
                        'hints' => ['The tablet on the left.'], 'why' => 'Airspace changes: a notice can close an area today that was open yesterday.'],
                    ['id' => 'zone', 'type' => 'choose', 'prompt' => 'The map shows the airfield’s controlled zone (red) touching the north edge of the survey area (blue). What do you do?', 'answer' => 0, 'outcome' => 'DRN-1.2',
                        'options' => ['Fly only the part outside the zone, unless the operator has permission for the zone, and set a geofence on that edge.', 'Fly it all: it is only the edge.', 'Fly higher over the zone so you are out of the way.'],
                        'hints' => ['Controlled airspace needs permission.'], 'why' => 'Controlled airspace near an airfield needs permission. A geofence stops the drone drifting in.',
                        'wrong' => [['on' => '*', 'effect' => 'beep', 'message' => 'Flying in controlled airspace without permission can endanger aircraft and break the law.']]],
                    ['id' => 'wind', 'type' => 'tap', 'target' => 'wind', 'prompt' => 'Measure the wind at the launch site.', 'sets' => ['wind' => 'read'], 'outcome' => 'DRN-2.1',
                        'hints' => ['The orange wind meter.'], 'why' => 'Strong wind drains the battery faster and can push the drone off its line.'],
                    ['id' => 'gusts', 'type' => 'choose', 'prompt' => 'Wind 22 km/h, gusting to 30. The drone’s limit is 38 km/h. Is that OK?', 'answer' => 0, 'outcome' => 'DRN-2.1',
                        'options' => ['Yes, inside the limit, but plan shorter legs and land with more battery left, because fighting the wind uses power.', 'No, never fly in any wind.', 'Yes, and there is no need to change the plan.'],
                        'hints' => ['Inside the limit, but it still costs battery.'], 'why' => 'Inside the limits you can fly, but plan for the extra power the wind costs.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'Within the drone’s limits you can fly safely with a sensible plan.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Gusts eat battery. Without a margin, you may not make it back.']]],
                    ['id' => 'puffy', 'type' => 'choose', 'only' => ['lipo'], 'critical' => true, 'prompt' => 'The flight battery doesn’t sit flat: it is puffed up and soft. What do you do?', 'answer' => 0, 'outcome' => 'DRN-6.2',
                        'options' => ['Take it out of service now: no flying, no charging. Put it in the fire-safe bag and use the spare.', 'Fly with it this once and replace it later.', 'Press it flat so it fits.'],
                        'hints' => ['Swelling means the cells are failing.'], 'why' => 'A swollen LiPo can catch fire, and it can lose power in flight. Never press, puncture or charge it.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'smoke', 'message' => 'A swollen pack can cut out in the air or catch fire.'], ['on' => 'option:2', 'effect' => 'smoke', 'message' => 'Pressing a swollen LiPo can short the cells and start a fire.']]],
                    ['id' => 'remove', 'type' => 'tap', 'target' => 'battery', 'only' => ['lipo'], 'prompt' => 'Slide the swollen battery out, gently.', 'sets' => ['battery' => 'out', 'bay' => 'empty'], 'outcome' => 'DRN-6.2',
                        'hints' => ['The puffed battery on top of the drone.'], 'why' => 'Gently: no pressure on the pack.'],
                    ['id' => 'bagit', 'type' => 'place', 'target' => 'battery', 'slot' => 'lipo-bag', 'only' => ['lipo'], 'prompt' => 'Put it in the fire-safe bag and label it “damaged, do not use”.', 'sets' => ['battery' => 'bag', 'lipo-bag' => 'full'], 'outcome' => 'DRN-6.1',
                        'hints' => ['The red bag on the right.'], 'why' => 'The bag contains a fire if it happens. It goes for safe disposal, not the bin.'],
                    ['id' => 'spare', 'type' => 'place', 'target' => 'battery-new', 'slot' => 'bay', 'only' => ['lipo'], 'prompt' => 'Fit the charged spare battery.', 'sets' => ['battery-new' => 'in', 'bay' => 'full'], 'outcome' => 'DRN-3.1',
                        'hints' => ['The green battery, then the battery bay.'], 'why' => 'Check the spare too: flat, firm, charged and the cells balanced.'],
                    ['id' => 'chip', 'type' => 'choose', 'only' => ['prop'], 'critical' => true, 'prompt' => 'One propeller has a small chip on its tip. What do you do?', 'answer' => 0, 'outcome' => 'DRN-5.1',
                        'options' => ['Replace both blades of that propeller before flying.', 'Fly: it is only a small chip.', 'Sand the chip smooth.'],
                        'hints' => ['A damaged blade is out of balance.'], 'why' => 'A chipped blade vibrates and can break apart at full speed.',
                        'wrong' => [['on' => '*', 'effect' => 'spark', 'message' => 'A damaged propeller can shatter in flight. Replace it.']]],
                    ['id' => 'propoff', 'type' => 'tap', 'target' => 'prop-damaged', 'only' => ['prop'], 'prompt' => 'Take off the chipped propeller.', 'sets' => ['prop-damaged' => 'off'], 'outcome' => 'DRN-5.1',
                        'hints' => ['The grey propeller at the front right.'], 'why' => 'Hold the motor bell still and turn the propeller the opposite way to the arrow.'],
                    ['id' => 'propon', 'type' => 'place', 'target' => 'prop-new', 'slot' => 'motor-mount', 'only' => ['prop'], 'prompt' => 'Fit the new propeller: same direction marking as the motor.', 'sets' => ['prop-new' => 'in'], 'outcome' => 'DRN-5.1',
                        'hints' => ['The new propeller on the bench, then the bare motor.'], 'why' => 'Propellers spin opposite ways on each diagonal. The wrong one and the drone flips on take-off.'],
                    ['id' => 'clamp', 'type' => 'tap', 'target' => 'gimbal-clamp', 'prompt' => 'Remove the gimbal clamp.', 'sets' => ['gimbal-clamp' => 'off'], 'outcome' => 'DRN-3.1',
                        'hints' => ['The orange clip under the camera.'], 'why' => 'Powering up with the clamp on strains the gimbal motors.'],
                    ['id' => 'remote', 'type' => 'tap', 'target' => 'controller', 'prompt' => 'Switch on the controller first.', 'sets' => ['controller' => 'on'], 'outcome' => 'DRN-3.1',
                        'hints' => ['The controller with two sticks.'], 'why' => 'Controller first, drone second: the drone is never powered without a link to you.',
                        'wrong' => [['on' => 'drone-power', 'effect' => 'beep', 'message' => 'Controller first, so the drone never has power without a link.']]],
                    ['id' => 'droneon', 'type' => 'tap', 'target' => 'drone-power', 'prompt' => 'Now switch on the drone.', 'sets' => ['drone-power' => 'on', 'status' => 'calibrate'], 'outcome' => 'DRN-3.1',
                        'hints' => ['The button on top of the drone.'], 'why' => 'Watch the status light and the controller for warnings.'],
                    ['id' => 'compass', 'type' => 'choose', 'prompt' => 'The status light flashes amber: the compass needs calibrating. You are next to a steel container. What do you do?', 'answer' => 0, 'sets' => ['status' => 'ok'], 'outcome' => 'DRN-5.2',
                        'options' => ['Move about 20 metres away from the container and vehicles, then calibrate.', 'Calibrate right here.', 'Ignore it and fly.'],
                        'hints' => ['Metal bends the magnetic field.'], 'why' => 'Steel nearby gives the compass a wrong heading, and the drone can fly off in the wrong direction.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'The steel will spoil the calibration.'], ['on' => 'option:2', 'effect' => 'beep', 'message' => 'A bad compass can send the drone the wrong way, out of control.']]],
                    ['id' => 'checks', 'type' => 'tap', 'target' => 'checklist', 'prompt' => 'Tick off the checklist.', 'sets' => ['checklist' => 'done'], 'outcome' => 'DRN-3.1',
                        'hints' => ['The white sheet on the bench.'], 'why' => 'The checklist catches what memory misses, every time.'],
                    ['id' => 'logit', 'type' => 'tap', 'target' => 'logbook', 'prompt' => 'Record the pre-flight in the flight log, with any part you replaced.', 'sets' => ['logbook' => 'written'], 'outcome' => 'DRN-1.4',
                        'hints' => ['The brown logbook.'], 'why' => 'The log is your proof of a safe operation and tracks every battery and part.'],
                ]],
        ],
        [
            'code' => 'DRN-S02', 'title' => 'Planning a survey with a farmer', 'minutes' => 6, 'weight' => 1, 'outcomes' => ['DRN-1.1', 'DRN-1.3', 'DRN-2.2', 'DRN-2.4', 'DRN-4.3'],
            'summary' => 'Talk a client through a crop survey: what you need from him, the airspace, his neighbours’ privacy, the weather and a written plan.',
            'content' => ['scene' => 'phone-call', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Mr Botha wants a drone survey of his maize fields to find the dry patches. He phones to book it.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Morning. I want you to fly over my maize and show me where it’s drying out. Can you come tomorrow?', 'prompt' => 'Answer him.', 'answer' => 0, 'outcome' => 'DRN-2.2',
                        'options' => ['Good morning, Mr Botha. Happy to help. Let me check a few things so we plan it safely and properly.', 'Sure, we’ll be there at eight.', 'Drones can’t do that.'],
                        'why' => 'Agree only once you have checked: the airspace, the permissions and the weather decide the date.', 'hints' => ['Friendly, but don’t promise before you check.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'You promised a date before checking the airspace, the permissions and the weather.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Multispectral surveys of crops are exactly what drones do well.']]],
                    ['id' => 'where', 'type' => 'choose', 'moment' => 'verify', 'line' => 'It’s the farm on the R30, about 8 km from the airfield.', 'prompt' => 'What does the airfield mean for the job?', 'answer' => 0, 'outcome' => 'DRN-1.1',
                        'options' => ['I’ll check the controlled airspace around the airfield, and our operator’s permission to fly there, before I confirm a date.', 'Nothing: we’ll fly low.', 'We just won’t tell anyone.'],
                        'why' => 'Near an airfield you need the right authorisation. Flying low doesn’t remove that.', 'hints' => ['Airspace and authorisation, before a date.'],
                        'wrong' => [['on' => '*', 'effect' => 'beep', 'message' => 'Flying near an airfield without checking and permission endangers aircraft and breaks the rules.']]],
                    ['id' => 'permit', 'type' => 'choose', 'moment' => 'comply', 'line' => 'It’s my land. Why do you need permission?', 'prompt' => 'Explain what you need from him.', 'answer' => 0, 'outcome' => 'DRN-1.3',
                        'options' => ['Your written permission to take off and fly over your land, and the boundaries, so we stay over your fields only.', 'We don’t need anything from you.', 'Just send us your ID number on WhatsApp.'],
                        'why' => 'Written landowner permission and clear boundaries protect him, the operator and his neighbours.', 'hints' => ['Permission and boundaries, in writing.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'You need the landowner’s permission in writing.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Ask only for what you need (POPIA), and not over chat.']]],
                    ['id' => 'privacy', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'My neighbour’s house is right on the edge of the field. Will that be a problem?', 'prompt' => 'His neighbour’s privacy:', 'answer' => 0, 'outcome' => 'DRN-4.3',
                        'options' => ['We’ll plan the flight to keep away from the house, point the camera at the crops, and blur anything personal before we hand over the images. It’s worth telling him we’re coming.', 'Not our problem: we’re on your land.', 'We’ll get some nice photos of his house too.'],
                        'why' => 'Respect people’s privacy: plan around homes, capture only what the job needs, and tell neighbours.', 'hints' => ['Plan away from the house, capture only crops.'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Filming a neighbour’s home invades his privacy and causes disputes.']]],
                    ['id' => 'weather', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'And if it’s windy tomorrow?', 'prompt' => 'Agree the plan.', 'answer' => 0, 'outcome' => 'DRN-2.4',
                        'options' => ['We’ll check the forecast the evening before and the wind on site. If it’s outside our limits we move to the next suitable day, at no extra cost.', 'We’ll fly anyway.', 'Then we cancel and you lose your deposit.'],
                        'why' => 'Weather is part of the risk assessment, and a fair plan for bad weather keeps the client’s trust.', 'hints' => ['Check, and have a fair backup day.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'beep', 'message' => 'Flying outside the limits risks the drone, the crop and people.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Weather isn’t his fault: punishing him for it loses the client.']]],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK, sounds good.', 'prompt' => 'Close the call.', 'answer' => 0, 'outcome' => 'DRN-2.2',
                        'options' => ['I’ll email you the plan, the permission form and the price today, and confirm the date once the airspace check is done.', 'See you tomorrow.', 'I’ll call you sometime.'],
                        'why' => 'A written plan with a clear next step: he knows what happens and when.', 'hints' => ['What he receives, and when.'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Mr Botha has nothing in writing and no clear next step.']]],
                ]],
        ],
        [
            'code' => 'DRN-S03', 'title' => 'Plan a roof inspection near an airfield', 'minutes' => 10, 'weight' => 2, 'outcomes' => ['DRN-1.2', 'DRN-2.1', 'DRN-2.2', 'DRN-3.1', 'DRN-3.2', 'DRN-4.1'],
            'summary' => 'Read the job card, plan a flight on the map that photographs three roofs while staying out of the airfield zone, away from a school, within sight and with battery to spare, then do the pre-flight checks.',
            'content' => ['scene' => 'flight-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 10, 'customer' => 'A property manager needs storm-damage photos of three roofs at Riverside Industrial Park today.'],
                'steps' => [
                    ['id' => 'card', 'type' => 'tap', 'target' => 'job-card', 'prompt' => 'Open job JOB-88 and read the job card.', 'sets' => ['job-card' => 'read'], 'outcome' => 'DRN-2.1', 'hints' => ['In the Job card window.'], 'why' => 'The card names the hazards before you plan: the airfield zone, the school and the wind.'],
                    ['id' => 'zone', 'type' => 'choose', 'prompt' => 'Part of the site is inside the airfield’s control zone. What does that mean for your plan?', 'answer' => 0, 'outcome' => 'DRN-1.2',
                        'options' => ['Keep the whole route outside the zone; flying inside needs air traffic control approval we do not have', 'Fly in quickly and low, nobody will notice', 'It only matters above 120 m'],
                        'hints' => ['Controlled airspace needs permission at any height.'], 'why' => 'Near aerodromes, a drone can meet aircraft on approach. Without approval, the zone is closed to you.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'critical', 'message' => 'That puts aircraft at risk and breaks the regulations; it can end your licence.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Controlled airspace applies at every height.']]],
                    ['id' => 'plan', 'type' => 'type', 'target' => 'plan', 'prompt' => 'Plan the flight on the map: photograph all three roofs and keep every rule on the checklist green. Then submit the plan.', 'answers' => ['ok'], 'sets' => ['plan' => 'approved'], 'outcome' => 'DRN-2.2',
                        'hints' => ['Go around the school on the west side, with 50 m to spare.', 'Come back east of the school but stay west of the airfield zone.'],
                        'why' => 'A plan that keeps clear of people and controlled airspace, stays in sight, and lands with a reserve is a plan you can defend.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'The plan breaks a rule. Look for the red line on the checklist.']]],
                    ['id' => 'checks', 'type' => 'choose', 'prompt' => 'Before you arm the drone, which checks do you do?', 'answer' => 0, 'outcome' => 'DRN-3.1',
                        'options' => ['Propellers and arms, battery charge and condition, compass and GPS, and the latest weather and notices', 'Just switch on: it was fine yesterday', 'Only the battery level'],
                        'hints' => ['Aircraft, power, navigation, conditions.'], 'why' => 'Most incidents start with something a two-minute check would have found.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'A chipped propeller or a drifting compass would not be caught.']]],
                    ['id' => 'takeoff', 'type' => 'tap', 'target' => 'takeoff', 'prompt' => 'Arm and take off to fly the plan.', 'sets' => ['takeoff' => 'done'], 'outcome' => 'DRN-3.2', 'hints' => ['In the Take-off window.'], 'why' => 'You fly the route you checked, and the photos match the client’s brief.'],
                ]],
        ],
    ];

    public const TASKS = [['DRN-P01', 'Pre-flight inspection and battery safety', 'DRN-S01']];
}
