import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_start_request_widget',
	() =>
		import(
			/* webpackChunkName: "widget-startRequestWidget" */ './views/widgets/StartRequestWidget.vue'
		),
)
