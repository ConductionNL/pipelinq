import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_crm_figures_widget',
	() =>
		import(
			/* webpackChunkName: "widget-crmFiguresWidget" */ './views/widgets/CrmFiguresWidget.vue'
		),
)
