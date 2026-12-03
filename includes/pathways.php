<?php
/**
 * The six Seedling to Canopy pathways, one for each Zingira Pesa service:
 * three monthly assignments each.
 *
 * @package Zingira_Canopy
 */

defined( 'ABSPATH' ) || exit;

function zcan_stages() {
	return array(
		1 => array( 'name' => 'Seedling', 'when' => 'Month 1', 'goal' => 'Explore your place and find the problem.' ),
		2 => array( 'name' => 'Sapling', 'when' => 'Month 2', 'goal' => 'Do the real work and measure it.' ),
		3 => array( 'name' => 'Canopy', 'when' => 'Month 3', 'goal' => 'Turn it into a plan people can fund.' ),
	);
}

function zcan_areas() {
	$areas = array(
		'nca' => array(
			'name'  => 'Natural Capital Accounting',
			'color' => '#1B76BD',
			'plain' => 'How to work out what the nature around you (rivers, trees, soil) is worth to people, so that leaders protect it.',
			'intro' => 'Measure and value the natural assets a community depends on, from water and soils to forests and fisheries, in terms decision-makers can act on.',
			'steps' => array(
				1 => array(
					'title' => 'List your local nature assets',
					'brief' => 'Choose one place you know well: a village, a ward, a river stretch or a school compound. Walk it and list the natural assets in it, such as forest patches, wetlands, springs, grazing land, farmland and big trees. Take a photo of each and note roughly how big it is.',
					'deliver' => 'A list of at least 8 assets with photos, sizes and where they are.',
				),
				2 => array(
					'title' => 'What nature gives, in numbers',
					'brief' => 'Pick two of your assets. Ask at least three people what they get from them each month, for example buckets of water, bundles of firewood, kilos of honey or grazing days, and what they would pay to buy the same thing. Put it in a simple table.',
					'deliver' => 'A table showing what each asset provides and its rough value in shillings per month.',
				),
				3 => array(
					'title' => 'Your nature account',
					'brief' => 'Turn your findings into a one-page "nature account" for your place: what is there, what it is worth, and what is being lost. Finish with one decision the county, school or community group should make because of it.',
					'deliver' => 'A one-page nature account with a chart, presented to your cohort in 3 minutes.',
				),
			),
		),
		'finance' => array(
			'name'  => 'Climate Finance Advisory',
			'color' => '#9A7420',
			'plain' => 'How climate and nature projects are paid for, and how to find funding and ask for it.',
			'intro' => 'Understand how climate and nature projects are costed, structured and financed, and how to connect them with funders.',
			'steps' => array(
				1 => array(
					'title' => 'Follow the money',
					'brief' => 'Find five funds, grants or programmes that pay for climate or nature work in your country, for example county climate funds, green bank loans, foundations or youth grants. For each, note who can apply, how much they give and the next deadline.',
					'deliver' => 'A table of five funding sources with links and deadlines.',
				),
				2 => array(
					'title' => 'Cost a real project',
					'brief' => 'Choose one small climate project near you, such as a tree nursery, a water tank, a solar dryer or a biogas unit. Find real prices for everything it needs and work out what it would cost to set up and to run for a year.',
					'deliver' => 'A simple budget with at least 8 lines and where each price came from.',
				),
				3 => array(
					'title' => 'Your funding pitch',
					'brief' => 'Match your project to one of your five funders. Write a one-page pitch: the problem, your solution, the budget, who benefits and how you will show results.',
					'deliver' => 'A one-page pitch, presented to your cohort in 3 minutes as if they were the funder.',
				),
			),
		),
		'markets' => array(
			'name'  => 'Carbon & Biodiversity Markets',
			'color' => '#2E9A4D',
			'plain' => 'How trees and nature can earn money through carbon and nature credits, and how communities get a fair share.',
			'intro' => 'Learn how forests, soils and biodiversity generate credits, and how projects share that income fairly with communities.',
			'steps' => array(
				1 => array(
					'title' => 'Measure a patch of trees',
					'brief' => 'Mark out a 20 m by 20 m plot in a woodland, farm or school compound. Count the trees, measure the trunk width of each at chest height with a tape, and name them if you can. Take a photo of the plot from each corner.',
					'deliver' => 'Your tree table, four corner photos and the plot location.',
				),
				2 => array(
					'title' => 'From trees to carbon',
					'brief' => 'Your mentor will share a simple sheet that turns trunk widths into tonnes of carbon. Work out the carbon in your plot, then find out what one tonne currently sells for on a voluntary carbon market. Explain in plain words what a credit is.',
					'deliver' => 'Your carbon estimate, the price you found with its source, and a 5-line explanation.',
				),
				3 => array(
					'title' => 'A fair deal for the community',
					'brief' => 'Imagine a carbon or biodiversity project on land near you. Who owns or uses the land? Who should be asked first? How should the income be shared? Talk to at least two people from the community before you write.',
					'deliver' => 'A one-page benefit-sharing plan, presented to your cohort in 3 minutes.',
				),
			),
		),
		'geo' => array(
			'name'  => 'Geospatial Intelligence & MRV',
			'color' => '#1E8BC6',
			'plain' => 'How to make maps and use satellite images to see how land is changing.',
			'intro' => 'Use mapping, satellite imagery and field data to track land change, and verify results on the ground.',
			'steps' => array(
				1 => array(
					'title' => 'Your first map',
					'brief' => 'Install QGIS (free) on a computer, or use Google Earth on a phone. Make a map of your village, ward or county showing roads, rivers and forests from OpenStreetMap. Add a title, a scale and your name.',
					'deliver' => 'Your map as an image or PDF, and one line on what you learned.',
				),
				2 => array(
					'title' => 'Spot the change',
					'brief' => 'Use Google Earth historical imagery or Sentinel-2 images to compare one place in two different years. Mark where land has changed, such as forest lost, farms grown or a river moved. Then visit 5 of those points and take a photo with the GPS location on.',
					'deliver' => 'A before-and-after image and your 5 ground photos with locations.',
				),
				3 => array(
					'title' => 'Prove it: a monitoring plan',
					'brief' => 'MRV means measuring, reporting and verifying results. Write a plan to track one change in your area every three months: what you will measure, with which tool, who will check it and how the community will see the results.',
					'deliver' => 'A one-page monitoring plan with a map, presented to your cohort in 3 minutes.',
				),
			),
		),
		'food' => array(
			'name'  => 'Climate-Smart Food Systems',
			'color' => '#A35F2C',
			'plain' => 'How farmers can keep growing through droughts and floods, and earn more from what they grow.',
			'intro' => 'Support farming that withstands drought and floods, and link it to stronger incomes and markets.',
			'steps' => array(
				1 => array(
					'title' => 'Farm walk',
					'brief' => 'Visit three farms near you. For each, record the crops or animals, the soil (colour, stones, erosion), the water source, and what was lost in the last drought or flood. Ask permission before taking photos.',
					'deliver' => 'A short table for the three farms and two photos per farm.',
				),
				2 => array(
					'title' => 'One practice that works',
					'brief' => 'Pick one climate-smart practice that would help these farms, such as mulching, zai pits, drought-tolerant seed, water harvesting or agroforestry. Find out how it is done, what it costs and where farmers can learn it. Try it on a small plot if you can.',
					'deliver' => 'A simple how-to guide (one page or a 2-minute video) a farmer could follow.',
				),
				3 => array(
					'title' => 'From farm to income',
					'brief' => 'Choose one product from your area, such as honey, indigenous vegetables, fruit or milk. Show how farmers could earn more from it through better quality, value addition, group selling or a new buyer.',
					'deliver' => 'A one-page income plan with prices and a buyer, presented to your cohort.',
				),
			),
		),
		'policy' => array(
			'name'  => 'Policy, ESG & Safeguards',
			'color' => '#11303F',
			'plain' => 'The rules that protect people and nature, and how to check that projects follow them.',
			'intro' => 'Understand the laws and standards that protect people and nature, and how projects and companies are held to account.',
			'steps' => array(
				1 => array(
					'title' => 'Know the rules',
					'brief' => 'Find two laws or policies that protect nature in your country or county, for example on forests, water, wildlife or climate change. For each, write in plain words what it says, who it protects and who enforces it.',
					'deliver' => 'A one-page plain-language summary of both, with links to the originals.',
				),
				2 => array(
					'title' => 'Check a real project',
					'brief' => 'Choose a project near you, such as a road, a factory, a quarry or a large farm. Find out whether people were consulted, what it does to land, water and neighbours, and what the company promised. Talk to at least two people affected by it.',
					'deliver' => 'A short report: what the project is, what people told you, and any gaps you found.',
				),
				3 => array(
					'title' => 'Your ESG scorecard',
					'brief' => 'ESG stands for environment, social and governance. Score your project on each with a simple traffic light (green, amber, red) and give your reasons. End with three practical fixes the project owner could make.',
					'deliver' => 'A one-page scorecard with three fixes, presented to your cohort in 3 minutes.',
				),
			),
		),
	);
	return apply_filters( 'zcan_areas', $areas );
}
