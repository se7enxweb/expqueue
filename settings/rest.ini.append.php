<?php /* #?ini charset="utf-8"?

[ApiOperationSettings]
# The feature set jobs of the Exponential API contract (doc/jobs-api.md): the jobs of the queue, own ones for every
# signed-in user, all with expqueue/view; cancel and retry. Off until a siteaccess switches it on with
# EnabledSetList[]=jobs. Only on a kernel with the operation catalogue; elsewhere this setting is not read.
ProviderList[]=expQueueApiOperations

*/ ?>
