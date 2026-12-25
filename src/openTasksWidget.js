import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_open_tasks_widget',
	() =>
		import(
			/* webpackChunkName: "widget-openTasksWidget" */ './views/widgets/OpenTasksWidget.vue'
		),
)
