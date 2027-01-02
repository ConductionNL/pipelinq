import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_deals_overview_widget',
	() =>
		import(
			/* webpackChunkName: "widget-dealsOverviewWidget" */ './views/widgets/DealsOverviewWidget.vue'
		),
)
