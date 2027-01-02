import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_my_requests_widget',
	() =>
		import(
			/* webpackChunkName: "widget-myRequestsWidget" */ './views/widgets/MyRequestsWidget.vue'
		),
)
