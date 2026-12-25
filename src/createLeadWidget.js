import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_create_lead_widget',
	() =>
		import(
			/* webpackChunkName: "widget-createLeadWidget" */ './views/widgets/CreateLeadWidget.vue'
		),
)
