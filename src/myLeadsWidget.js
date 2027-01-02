import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_my_leads_widget',
	() =>
		import(
			/* webpackChunkName: "widget-myLeadsWidget" */ './views/widgets/MyLeadsWidget.vue'
		),
)
