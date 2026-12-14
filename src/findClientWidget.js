import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_find_client_widget',
	() =>
		import(
			/* webpackChunkName: "widget-findClientWidget" */ './views/widgets/FindClientWidget.vue'
		),
)
